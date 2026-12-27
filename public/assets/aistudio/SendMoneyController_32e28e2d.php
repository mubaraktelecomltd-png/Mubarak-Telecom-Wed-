<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SendMoneyController extends Controller
{
    /**
     * Resolve site name and logo from database settings if available.
     */
    private function resolveBranding(): array
    {
        $siteName = null;
        $logoUrl = null;

        foreach (['general_settings', 'site_settings', 'settings', 'app_settings'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $row = DB::table($table)->orderBy('id', 'asc')->first();
            if (!$row) {
                continue;
            }

            foreach (['site_name', 'app_name', 'brand_name', 'company_name', 'title', 'name'] as $col) {
                if (isset($row->{$col}) && trim((string) $row->{$col}) !== '') {
                    $siteName = trim((string) $row->{$col});
                    break;
                }
            }

            foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo', 'favicon'] as $logoCol) {
                if (isset($row->{$logoCol}) && trim((string) $row->{$logoCol}) !== '') {
                    $rawLogo = trim((string) $row->{$logoCol});
                    if (preg_match('#^https?://#i', $rawLogo)) {
                        $logoUrl = $rawLogo;
                    } else {
                        $cleanPath = ltrim(preg_replace('#^(public/|storage/)#', '', $rawLogo), '/');
                        if (file_exists(public_path($cleanPath))) {
                            $logoUrl = asset($cleanPath);
                        } elseif (file_exists(public_path('storage/' . $cleanPath))) {
                            $logoUrl = asset('storage/' . $cleanPath);
                        } else {
                            $logoUrl = asset($cleanPath);
                        }
                    }
                    break;
                }
            }

            if ($siteName || $logoUrl) {
                break;
            }
        }

        if (!$siteName) {
            $envName = (string) config('app.name', '');
            $siteName = ($envName !== '' && strtoupper($envName) !== 'TELECOM SERVER PRO')
                ? $envName
                : 'TELECOM MY';
        }

        if (!$logoUrl) {
            foreach (['images/logo.png', 'images/logo.jpg', 'assets/images/logo.png', 'uploads/logo.png', 'logo.png'] as $file) {
                if (file_exists(public_path($file))) {
                    $logoUrl = asset($file);
                    break;
                }
            }
        }

        return [
            'siteName' => $siteName,
            'logoUrl'  => $logoUrl,
        ];
    }

    /**
     * Resolve service charge rate (per 1000 BDT) based on sender reseller level.
     */
    private function resolveChargeRatePerThousand(User $sender): float
    {
        if (Schema::hasTable('reseller_levels') && !empty($sender->reseller_level_id)) {
            $level = DB::table('reseller_levels')->where('id', $sender->reseller_level_id)->first();
            if ($level) {
                foreach (['transfer_charge_per_1000', 'send_money_charge', 'service_charge', 'charge_rate'] as $col) {
                    if (isset($level->{$col}) && is_numeric($level->{$col})) {
                        return max(0.0, (float) $level->{$col});
                    }
                }
            }
        }

        return 0.0;
    }

    /**
     * Verify user PIN (supports hashed or plain/fixed PIN).
     */
    private function verifyPin(User $user, string $plainPin): bool
    {
        $storedPin = (string) ($user->pin ?? '');
        if ($storedPin === '' || $plainPin === '') {
            return false;
        }

        return str_starts_with($storedPin, '$2y$')
            ? Hash::check($plainPin, $storedPin)
            : hash_equals($storedPin, $plainPin);
    }

    /**
     * Check whether recipient is a registered & active account.
     */
    private function isRecipientRegisteredAndActive(User $recipient): bool
    {
        if (isset($recipient->status)) {
            $st = strtolower(trim((string) $recipient->status));
            if (in_array($st, ['inactive', 'suspended', 'banned', 'blocked', 'pending'], true)) {
                return false;
            }
        }

        if (isset($recipient->is_active) && !$recipient->is_active) {
            return false;
        }

        if (isset($recipient->is_banned) && $recipient->is_banned) {
            return false;
        }

        return true;
    }

    /**
     * Find registered recipient by username or phone number variants (8801..., 01..., +8801...).
     */
    private function findRecipientByIdentifier(string $rawIdentifier): ?User
    {
        $clean = ltrim(trim($rawIdentifier), '@');
        if ($clean === '') {
            return null;
        }

        $byUsername = User::whereRaw('LOWER(username) = ?', [mb_strtolower($clean)])->first();
        if ($byUsername) {
            return $byUsername;
        }

        if (!Schema::hasColumn('users', 'phone')) {
            return null;
        }

        $digitsOnly = preg_replace('/\D+/', '', $clean);
        if ($digitsOnly === '') {
            return null;
        }

        $candidates = [$clean, $digitsOnly];
        if (str_starts_with($digitsOnly, '880') && strlen($digitsOnly) >= 13) {
            $local = '0' . substr($digitsOnly, 3);
            $candidates[] = $local;
            $candidates[] = '+88' . $local;
        } elseif (str_starts_with($digitsOnly, '01') && strlen($digitsOnly) === 11) {
            $intl = '88' . $digitsOnly;
            $candidates[] = $intl;
            $candidates[] = '+' . $intl;
        }

        $candidates = array_values(array_unique(array_filter($candidates)));

        return User::whereIn('phone', $candidates)->first();
    }

    /**
     * Resolve wallet column name in users table ('balance' for Main, 'drive_balance' or fallback for Drive).
     */
    private function resolveWalletColumn(string $wallet): ?string
    {
        if ($wallet === 'drive') {
            foreach (['drive_balance', 'drive', 'drive_wallet'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    return $col;
                }
            }
            return null;
        }

        foreach (['balance', 'main_balance', 'wallet_balance'] as $col) {
            if (Schema::hasColumn('users', $col)) {
                return $col;
            }
        }

        return null;
    }

    /**
     * Store in-app notification & send external push notification (FCM / OneSignal) if configured.
     */
    private function sendPushNotificationToUser(User $targetUser, string $title, string $message, array $meta = []): void
    {
        try {
            // 1. Save into database notifications table if available
            foreach (['notifications', 'user_notifications'] as $notifTable) {
                if (!Schema::hasTable($notifTable)) {
                    continue;
                }

                $row = [];
                if (Schema::hasColumn($notifTable, 'user_id')) {
                    $row['user_id'] = $targetUser->id;
                } elseif (Schema::hasColumn($notifTable, 'notifiable_id')) {
                    $row['notifiable_id'] = $targetUser->id;
                    if (Schema::hasColumn($notifTable, 'notifiable_type')) {
                        $row['notifiable_type'] = User::class;
                    }
                }

                if (Schema::hasColumn($notifTable, 'title')) {
                    $row['title'] = $title;
                }
                if (Schema::hasColumn($notifTable, 'message')) {
                    $row['message'] = $message;
                } elseif (Schema::hasColumn($notifTable, 'body')) {
                    $row['body'] = $message;
                }

                if (Schema::hasColumn($notifTable, 'data')) {
                    $row['data'] = json_encode($meta, JSON_UNESCAPED_UNICODE);
                }
                if (Schema::hasColumn($notifTable, 'is_read')) {
                    $row['is_read'] = 0;
                }
                if (Schema::hasColumn($notifTable, 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn($notifTable, 'updated_at')) {
                    $row['updated_at'] = now();
                }

                if (!empty($row)) {
                    DB::table($notifTable)->insert($row);
                }
                break;
            }

            // 2. Collect device push tokens (FCM / OneSignal / Expo) if stored on user or tokens table
            $tokens = [];
            foreach (['fcm_token', 'device_token', 'push_token', 'onesignal_player_id'] as $tokCol) {
                if (isset($targetUser->{$tokCol}) && trim((string) $targetUser->{$tokCol}) !== '') {
                    $tokens[] = trim((string) $targetUser->{$tokCol});
                }
            }

            foreach (['device_tokens', 'fcm_tokens', 'user_devices'] as $devTable) {
                if (Schema::hasTable($devTable) && Schema::hasColumn($devTable, 'user_id')) {
                    $colName = Schema::hasColumn($devTable, 'token')
                        ? 'token'
                        : (Schema::hasColumn($devTable, 'fcm_token') ? 'fcm_token' : (Schema::hasColumn($devTable, 'device_token') ? 'device_token' : null));
                    if ($colName) {
                        $extraTokens = DB::table($devTable)
                            ->where('user_id', $targetUser->id)
                            ->pluck($colName)
                            ->filter()
                            ->map(fn ($t) => trim((string) $t))
                            ->all();
                        $tokens = array_merge($tokens, $extraTokens);
                    }
                }
            }

            $tokens = array_values(array_unique(array_filter($tokens)));
            if (empty($tokens)) {
                return;
            }

            // 3. Dispatch Firebase Legacy Server Key if configured in env/services
            $fcmServerKey = (string) (config('services.fcm.server_key') ?? env('FCM_SERVER_KEY', ''));
            if ($fcmServerKey !== '') {
                Http::timeout(6)
                    ->withHeaders([
                        'Authorization' => 'key=' . $fcmServerKey,
                        'Content-Type'  => 'application/json',
                    ])
                    ->post('https://fcm.googleapis.com/fcm/send', [
                        'registration_ids' => $tokens,
                        'priority'         => 'high',
                        'notification'     => [
                            'title' => $title,
                            'body'  => $message,
                            'sound' => 'default',
                        ],
                        'data'             => array_merge($meta, [
                            'title'   => $title,
                            'message' => $message,
                        ]),
                    ]);
            }

            // 4. Dispatch OneSignal REST API if configured
            $onesignalAppId = (string) (config('services.onesignal.app_id') ?? env('ONESIGNAL_APP_ID', ''));
            $onesignalApiKey = (string) (config('services.onesignal.rest_api_key') ?? env('ONESIGNAL_REST_API_KEY', ''));
            if ($onesignalAppId !== '' && $onesignalApiKey !== '') {
                Http::timeout(6)
                    ->withHeaders([
                        'Authorization' => 'Basic ' . $onesignalApiKey,
                        'Content-Type'  => 'application/json',
                    ])
                    ->post('https://onesignal.com/api/v1/notifications', [
                        'app_id'             => $onesignalAppId,
                        'include_player_ids' => $tokens,
                        'headings'           => ['en' => $title],
                        'contents'           => ['en' => $message],
                        'data'               => $meta,
                    ]);
            }
        } catch (\Throwable $e) {
            Log::warning('SendMoney push notification failed: ' . $e->getMessage());
        }
    }

    public function index(Request $request)
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $branding = $this->resolveBranding();
        $chargePer1000 = $this->resolveChargeRatePerThousand($user);

        return view('user.send-money', [
            'user'          => $user,
            'siteName'      => $branding['siteName'],
            'logoUrl'       => $branding['logoUrl'],
            'chargePer1000' => $chargePer1000,
        ]);
    }

    public function checkUsername(Request $request)
    {
        /** @var User $currentUser */
        $currentUser = Auth::guard('web')->user();
        $raw = trim((string) $request->query('username', ''));
        $clean = ltrim($raw, '@');

        if ($clean === '') {
            return response()->json([
                'valid'   => false,
                'message' => 'ইউজারনেম বা রেজিস্টার্ড নম্বর লিখুন।',
            ]);
        }

        $recipient = $this->findRecipientByIdentifier($clean);

        if (!$recipient) {
            return response()->json([
                'valid'   => false,
                'message' => 'এই ইউজার বা নম্বরটি রেজিস্ট্রেশন করা নেই!',
            ]);
        }

        if ((int) $recipient->id === (int) $currentUser->id) {
            return response()->json([
                'valid'   => false,
                'message' => 'নিজের অ্যাকাউন্টে সেন্ড মানি করা যাবে না।',
            ]);
        }

        if (!$this->isRecipientRegisteredAndActive($recipient)) {
            return response()->json([
                'valid'   => false,
                'message' => 'এই ইউজার অ্যাকাউন্টটি বর্তমানে সক্রিয় (Active) নেই!',
            ]);
        }

        $displayId = $recipient->username ?: ($recipient->phone ?: ('User #' . $recipient->id));

        return response()->json([
            'valid'    => true,
            'username' => $recipient->username ?: $recipient->phone,
            'name'     => $recipient->name ?: $displayId,
            'message'  => 'Verified Registered User: ' . $displayId . ' (Active)',
        ]);
    }

    public function store(Request $request)
    {
        /** @var User $authUser */
        $authUser = Auth::guard('web')->user();

        $validated = $request->validate([
            'from_wallet'        => ['required', 'in:main,drive'],
            'to_wallet'          => ['required', 'in:main,drive'],
            'recipient_username' => ['required', 'string', 'max:100'],
            'amount'             => ['required', 'numeric', 'min:1'],
            'note'               => ['nullable', 'string', 'max:255'],
            'pin'                => ['required', 'string', 'min:4', 'max:6'],
        ], [
            'from_wallet.required'        => 'আপনার কোন ব্যালেন্স থেকে কাটবে তা সিলেক্ট করুন।',
            'to_wallet.required'          => 'প্রাপকের কোন ব্যালেন্সে জমা হবে তা সিলেক্ট করুন।',
            'recipient_username.required' => 'প্রাপকের রেজিস্টার্ড ইউজারনেম বা নম্বর দিন।',
            'amount.required'             => 'ট্রান্সফার অ্যামাউন্ট লিখুন।',
            'amount.min'                  => 'সর্বনিম্ন ৳1.00 ট্রান্সফার করা যাবে।',
            'pin.required'                => 'Security PIN দিন।',
        ]);

        if (!$this->verifyPin($authUser, (string) $validated['pin'])) {
            return back()->withInput()->with('error', 'ভুল Security PIN দিয়েছেন! লেনদেন বাতিল করা হয়েছে।');
        }

        $cleanIdentifier = ltrim(trim((string) $validated['recipient_username']), '@');
        $amount = round((float) $validated['amount'], 2);
        $fromWallet = strtolower((string) $validated['from_wallet']);
        $toWallet = strtolower((string) $validated['to_wallet']);
        $note = trim((string) ($validated['note'] ?? ''));

        $chargePer1000 = $this->resolveChargeRatePerThousand($authUser);
        $charge = round(($amount / 1000.0) * $chargePer1000, 2);
        $totalDebit = round($amount + $charge, 2);

        $senderCol = $this->resolveWalletColumn($fromWallet);
        $receiverCol = $this->resolveWalletColumn($toWallet);

        if (!$senderCol) {
            return back()->withInput()->with('error', 'Sender wallet (' . strtoupper($fromWallet) . ') কলাম পাওয়া যায়নি।');
        }

        if (!$receiverCol) {
            return back()->withInput()->with('error', 'Receiver wallet (' . strtoupper($toWallet) . ') কলাম পাওয়া যায়নি।');
        }

        $resolvedTargetLabel = $cleanIdentifier;
        $trxRef = 'SM' . strtoupper(uniqid());
        $senderNotifData = null;
        $receiverNotifData = null;

        try {
            DB::transaction(function () use (
                $authUser,
                $cleanIdentifier,
                $amount,
                $charge,
                $totalDebit,
                $fromWallet,
                $toWallet,
                $senderCol,
                $receiverCol,
                $note,
                $trxRef,
                &$resolvedTargetLabel,
                &$senderNotifData,
                &$receiverNotifData
            ) {
                $sender = User::where('id', $authUser->id)->lockForUpdate()->first();
                if (!$sender) {
                    throw new \RuntimeException('প্রেরক অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                $found = $this->findRecipientByIdentifier($cleanIdentifier);
                if (!$found) {
                    throw new \RuntimeException('প্রাপক ইউজার বা নম্বরটি রেজিস্ট্রেশন করা নেই!');
                }

                $recipient = User::where('id', $found->id)->lockForUpdate()->first();
                if (!$recipient) {
                    throw new \RuntimeException('প্রাপক অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                if ((int) $recipient->id === (int) $sender->id) {
                    throw new \RuntimeException('নিজের অ্যাকাউন্টে সেন্ড মানি করা যাবে না।');
                }

                if (!$this->isRecipientRegisteredAndActive($recipient)) {
                    throw new \RuntimeException('প্রাপক ইউজার অ্যাকাউন্টটি Active নয়!');
                }

                $resolvedTargetLabel = $recipient->username ?: ($recipient->phone ?: ('User #' . $recipient->id));
                $senderLabel = $sender->username ?: ($sender->phone ?: ('User #' . $sender->id));

                $senderCurrentBal = round((float) ($sender->{$senderCol} ?? 0), 2);
                if ($senderCurrentBal < $totalDebit) {
                    throw new \RuntimeException(
                        'পর্যাপ্ত ' . strtoupper($fromWallet) . ' ব্যালেন্স নেই! প্রয়োজন: ৳' . number_format($totalDebit, 2)
                        . ' (বর্তমান ব্যালেন্স: ৳' . number_format($senderCurrentBal, 2) . ')'
                    );
                }

                $senderAfterBal = round($senderCurrentBal - $totalDebit, 2);
                $receiverCurrentBal = round((float) ($recipient->{$receiverCol} ?? 0), 2);
                $receiverAfterBal = round($receiverCurrentBal + $amount, 2);

                // Automatic instant balance update on both sender & receiver selected wallets
                DB::table('users')
                    ->where('id', $sender->id)
                    ->update([
                        $senderCol   => $senderAfterBal,
                        'updated_at' => now(),
                    ]);

                DB::table('users')
                    ->where('id', $recipient->id)
                    ->update([
                        $receiverCol => $receiverAfterBal,
                        'updated_at' => now(),
                    ]);

                if (Schema::hasTable('balance_transfers')) {
                    $insertData = [
                        'sender_id'   => $sender->id,
                        'receiver_id' => $recipient->id,
                        'amount'      => $amount,
                        'charge'      => $charge,
                        'source'      => $fromWallet,
                        'note'        => $note !== ''
                            ? $note
                            : ('Auto Send Money (' . strtoupper($fromWallet) . ' → ' . strtoupper($toWallet) . ')'),
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ];

                    if (Schema::hasColumn('balance_transfers', 'to_wallet')) {
                        $insertData['to_wallet'] = $toWallet;
                    } elseif (Schema::hasColumn('balance_transfers', 'target_wallet')) {
                        $insertData['target_wallet'] = $toWallet;
                    }

                    if (Schema::hasColumn('balance_transfers', 'status')) {
                        $insertData['status'] = 'completed';
                    }

                    if (Schema::hasColumn('balance_transfers', 'trx_id')) {
                        $insertData['trx_id'] = $trxRef;
                    }

                    DB::table('balance_transfers')->insert($insertData);
                }

                // Prepare push notifications for BOTH sender and receiver
                $senderNotifData = [
                    'user'    => $sender,
                    'title'   => 'Send Money Successful',
                    'message' => '৳' . number_format($amount, 2)
                        . ' (' . strtoupper($fromWallet) . ' → ' . strtoupper($toWallet) . ') @'
                        . $resolvedTargetLabel . ' এর অ্যাকাউন্টে পাঠানো হয়েছে। Charge: ৳'
                        . number_format($charge, 2) . ', New ' . strtoupper($fromWallet)
                        . ' Bal: ৳' . number_format($senderAfterBal, 2),
                    'meta'    => [
                        'type'          => 'send_money_sent',
                        'trx_id'        => $trxRef,
                        'amount'        => $amount,
                        'charge'        => $charge,
                        'from_wallet'   => $fromWallet,
                        'to_wallet'     => $toWallet,
                        'recipient'     => $resolvedTargetLabel,
                        'after_balance' => $senderAfterBal,
                    ],
                ];

                $receiverNotifData = [
                    'user'    => $recipient,
                    'title'   => 'Balance Received',
                    'message' => '@' . $senderLabel . ' থেকে ৳' . number_format($amount, 2)
                        . ' আপনার ' . strtoupper($toWallet) . ' ব্যালেন্সে যুক্ত হয়েছে। New '
                        . strtoupper($toWallet) . ' Bal: ৳' . number_format($receiverAfterBal, 2),
                    'meta'    => [
                        'type'          => 'send_money_received',
                        'trx_id'        => $trxRef,
                        'amount'        => $amount,
                        'from_wallet'   => $fromWallet,
                        'to_wallet'     => $toWallet,
                        'sender'        => $senderLabel,
                        'after_balance' => $receiverAfterBal,
                    ],
                ];
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'সেন্ড মানি সম্পন্ন করা যায়নি। অনুগ্রহ করে আবার চেষ্টা করুন।');
        }

        if ($senderNotifData !== null) {
            $this->sendPushNotificationToUser(
                $senderNotifData['user'],
                $senderNotifData['title'],
                $senderNotifData['message'],
                $senderNotifData['meta']
            );
        }

        if ($receiverNotifData !== null) {
            $this->sendPushNotificationToUser(
                $receiverNotifData['user'],
                $receiverNotifData['title'],
                $receiverNotifData['message'],
                $receiverNotifData['meta']
            );
        }

        return redirect()
            ->route('user.history', ['category' => 'payment'])
            ->with(
                'success',
                'সফলভাবে ৳' . number_format($amount, 2)
                . ' (' . strtoupper($fromWallet) . ' → ' . strtoupper($toWallet) . ') '
                . '@' . $resolvedTargetLabel . ' এর অ্যাকাউন্টে পাঠানো হয়েছে এবং উভয় ইউজারে নোটিফিকেশন পাঠানো হয়েছে!'
            );
    }
}
