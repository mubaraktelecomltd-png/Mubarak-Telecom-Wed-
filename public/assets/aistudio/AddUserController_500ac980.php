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
use Illuminate\Support\Str;

class AddUserController extends Controller
{
    private const CANONICAL_ORDER = [
        'super_admin' => ['label' => 'Super Admin', 'rank' => 1, 'charge' => 0.0,  'bonus' => 0.0],
        'sub_admin'   => ['label' => 'Sub Admin',   'rank' => 2, 'charge' => 20.0, 'bonus' => 0.0],
        'house'       => ['label' => 'House',       'rank' => 3, 'charge' => 15.0, 'bonus' => 10.0],
        'dgm'         => ['label' => 'DGM',         'rank' => 4, 'charge' => 15.0, 'bonus' => 8.0],
        'dealer'      => ['label' => 'Dealer',      'rank' => 5, 'charge' => 10.0, 'bonus' => 6.0],
        'seller'      => ['label' => 'Seller',      'rank' => 6, 'charge' => 5.0,  'bonus' => 4.0],
        'retailer'    => ['label' => 'Retailer',    'rank' => 7, 'charge' => 0.0,  'bonus' => 2.0],
    ];

    private function extractCleanString(mixed $value): string
    {
        if (is_null($value)) {
            return '';
        }

        if (is_array($value)) {
            foreach (['display_name', 'name', 'title', 'label', 'level_name', 'slug'] as $k) {
                if (!empty($value[$k]) && is_scalar($value[$k])) {
                    return trim((string) $value[$k]);
                }
            }
            return '';
        }

        if (is_object($value)) {
            foreach (['display_name', 'name', 'title', 'label', 'level_name', 'slug'] as $k) {
                if (isset($value->{$k}) && is_scalar($value->{$k}) && trim((string) $value->{$k}) !== '') {
                    return trim((string) $value->{$k});
                }
            }
            return '';
        }

        $str = trim((string) $value);
        if ($str === '') {
            return '';
        }

        if (str_starts_with($str, '{') || str_starts_with($str, '[')) {
            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                return $this->extractCleanString($decoded);
            }
        }

        return $str;
    }

    private function normalizeLevelKey(string $raw): string
    {
        $s = strtolower(trim($raw));
        $s = preg_replace('/[^a-z0-9]+/', '_', $s);
        $s = trim((string) $s, '_');

        if ($s === 'super_admin' || $s === 'superadmin' || str_contains($s, 'super')) {
            return 'super_admin';
        }
        if ($s === 'sub_admin' || $s === 'subadmin' || (str_contains($s, 'sub') && str_contains($s, 'admin'))) {
            return 'sub_admin';
        }
        if ($s === 'admin') {
            return 'super_admin';
        }
        if (str_contains($s, 'house')) {
            return 'house';
        }
        if (str_contains($s, 'dgm')) {
            return 'dgm';
        }
        if (str_contains($s, 'dealer')) {
            return 'dealer';
        }
        if (str_contains($s, 'seller') || str_contains($s, 'reseller')) {
            return 'seller';
        }
        if (str_contains($s, 'retailer')) {
            return 'retailer';
        }

        return $s;
    }

    /**
     * Extract numeric charge/bonus from a row across all possible column names,
     * falling back to canonical or setting-based values if DB columns are 0 or null.
     */
    private function resolveLevelChargeAndBonus(object $row, string $key, array $fallbackMeta): array
    {
        $chargeCols = [
            'add_user_charge', 'user_add_charge', 'create_user_charge',
            'account_fee', 'registration_fee', 'create_fee', 'fee', 'charge', 'price', 'amount'
        ];
        $bonusCols = [
            'referral_bonus', 'ref_bonus', 'reference_bonus', 'referrer_bonus', 'commission', 'bonus'
        ];

        $charge = null;
        foreach ($chargeCols as $col) {
            if (Schema::hasColumn('reseller_levels', $col) && isset($row->{$col}) && is_numeric($row->{$col})) {
                $val = round((float) $row->{$col}, 2);
                if ($val > 0) {
                    $charge = $val;
                    break;
                }
                if ($charge === null) {
                    $charge = 0.0;
                }
            }
        }

        // If table has numeric 0 or column missing, check if another numeric column has positive fee
        if ($charge === null || $charge === 0.0) {
            foreach (get_object_vars($row) as $prop => $val) {
                if (in_array($prop, ['id', 'rank', 'priority', 'level_order', 'sort_order', 'order', 'status', 'is_active'], true)) {
                    continue;
                }
                if (str_contains($prop, 'charge') || str_contains($prop, 'fee') || str_contains($prop, 'price')) {
                    if (is_numeric($val) && (float) $val > 0) {
                        $charge = round((float) $val, 2);
                        break;
                    }
                }
            }
        }

        if ($charge === null || ($charge === 0.0 && $key !== 'retailer' && $key !== 'super_admin')) {
            $charge = round((float) ($fallbackMeta['charge'] ?? 0.0), 2);
        }

        $bonus = null;
        foreach ($bonusCols as $col) {
            if (Schema::hasColumn('reseller_levels', $col) && isset($row->{$col}) && is_numeric($row->{$col})) {
                $val = round((float) $row->{$col}, 2);
                if ($val > 0) {
                    $bonus = $val;
                    break;
                }
                if ($bonus === null) {
                    $bonus = 0.0;
                }
            }
        }

        if ($bonus === null || ($bonus === 0.0 && $key !== 'super_admin' && $key !== 'sub_admin')) {
            $bonus = round((float) ($fallbackMeta['bonus'] ?? 0.0), 2);
        }

        return [
            'charge' => round((float) $charge, 2),
            'bonus'  => round((float) $bonus, 2),
        ];
    }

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
                if (isset($row->{$col})) {
                    $candidate = $this->extractCleanString($row->{$col});
                    if ($candidate !== '') {
                        $siteName = $candidate;
                        break;
                    }
                }
            }

            foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo', 'favicon'] as $logoCol) {
                if (isset($row->{$logoCol})) {
                    $rawLogo = $this->extractCleanString($row->{$logoCol});
                    if ($rawLogo !== '') {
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

    private function resolveHierarchy(User $creator): array
    {
        $levelsByKey = [];
        foreach (self::CANONICAL_ORDER as $key => $meta) {
            $levelsByKey[$key] = [
                'id'     => $meta['rank'],
                'key'    => $key,
                'slug'   => $key,
                'name'   => $meta['label'],
                'rank'   => $meta['rank'],
                'charge' => round((float) $meta['charge'], 2),
                'bonus'  => round((float) $meta['bonus'], 2),
            ];
        }

        $dbLevelsById = [];
        if (Schema::hasTable('reseller_levels')) {
            $query = DB::table('reseller_levels');
            if (Schema::hasColumn('reseller_levels', 'status')) {
                $query->whereIn('status', [1, '1', 'active', 'Active']);
            } elseif (Schema::hasColumn('reseller_levels', 'is_active')) {
                $query->where('is_active', 1);
            }

            $rows = $query->orderBy('id', 'asc')->get();
            foreach ($rows as $row) {
                $rawLabel = $this->extractCleanString(
                    $row->name ?? $row->display_name ?? $row->title ?? $row->level_name ?? ''
                );
                $key = $this->normalizeLevelKey($rawLabel);
                if (!isset($levelsByKey[$key])) {
                    continue;
                }

                $rates = $this->resolveLevelChargeAndBonus($row, $key, self::CANONICAL_ORDER[$key]);
                $fallbackName = (string) ($levelsByKey[$key]['name'] ?? self::CANONICAL_ORDER[$key]['label']);
                $displayName = ($rawLabel !== '' && !str_contains($rawLabel, '{'))
                    ? $rawLabel
                    : $fallbackName;

                $levelsByKey[$key] = [
                    'id'     => (int) $row->id,
                    'key'    => $key,
                    'slug'   => $key,
                    'name'   => $displayName,
                    'rank'   => (int) self::CANONICAL_ORDER[$key]['rank'],
                    'charge' => $rates['charge'],
                    'bonus'  => $rates['bonus'],
                ];
                $dbLevelsById[(int) $row->id] = $levelsByKey[$key];
            }
        }

        $creatorLevel = null;
        if (!empty($creator->reseller_level_id) && isset($dbLevelsById[(int) $creator->reseller_level_id])) {
            $creatorLevel = $dbLevelsById[(int) $creator->reseller_level_id];
        }

        if (!$creatorLevel) {
            foreach (['level', 'role', 'user_type', 'reseller_level'] as $col) {
                if (isset($creator->{$col})) {
                    $cleanVal = $this->extractCleanString($creator->{$col});
                    if ($cleanVal !== '') {
                        $k = $this->normalizeLevelKey($cleanVal);
                        if (isset($levelsByKey[$k])) {
                            $creatorLevel = $levelsByKey[$k];
                            break;
                        }
                    }
                }
            }
        }

        if (!$creatorLevel) {
            $creatorLevel = $levelsByKey['sub_admin'];
        }

        $creatorRank = (int) ($creatorLevel['rank'] ?? 2);

        $allowedLevels = array_values(array_filter(
            array_values($levelsByKey),
            fn ($lvl) => (int) ($lvl['rank'] ?? 999) > $creatorRank
        ));

        usort($allowedLevels, fn ($a, $b) => ((int) ($a['rank'] ?? 999)) <=> ((int) ($b['rank'] ?? 999)));

        return [
            'creatorLevel'  => [
                'id'   => (int) ($creatorLevel['id'] ?? 0),
                'key'  => (string) ($creatorLevel['key'] ?? 'sub_admin'),
                'name' => (string) ($creatorLevel['name'] ?? 'Sub Admin'),
                'rank' => $creatorRank,
            ],
            'allowedLevels' => $allowedLevels,
        ];
    }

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

    private function findReferrerByCodeOrLink(?string $rawInput): ?User
    {
        $input = trim((string) $rawInput);
        if ($input === '') {
            return null;
        }

        if (str_contains($input, '://') || str_contains($input, '?')) {
            $parsedUrl = parse_url($input);
            if (!empty($parsedUrl['query'])) {
                parse_str($parsedUrl['query'], $qs);
                foreach (['ref', 'referral', 'referral_code', 'code', 'sponsor'] as $key) {
                    if (!empty($qs[$key])) {
                        $input = trim((string) $qs[$key]);
                        break;
                    }
                }
            } elseif (!empty($parsedUrl['path'])) {
                $parts = array_values(array_filter(explode('/', $parsedUrl['path'])));
                if (!empty($parts)) {
                    $input = trim((string) end($parts));
                }
            }
        }

        $code = ltrim($input, '@');
        if ($code === '') {
            return null;
        }

        $query = User::query()->where(function ($q) use ($code) {
            $lower = mb_strtolower($code);
            $q->whereRaw('LOWER(username) = ?', [$lower]);

            foreach (['referral_code', 'ref_code', 'sponsor_code', 'affiliate_code', 'phone'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $q->orWhereRaw("LOWER({$col}) = ?", [$lower]);
                }
            }
        });

        $referrer = $query->first();
        if (!$referrer) {
            return null;
        }

        if (isset($referrer->status)) {
            $st = strtolower(trim((string) $referrer->status));
            if (in_array($st, ['inactive', 'suspended', 'banned', 'blocked', 'pending'], true)) {
                return null;
            }
        }

        if (isset($referrer->is_active) && !$referrer->is_active) {
            return null;
        }

        return $referrer;
    }

    private function normalizePhone(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', trim($rawPhone));
        if (str_starts_with($digits, '01') && strlen($digits) === 11) {
            return '88' . $digits;
        }
        return $digits !== '' ? $digits : trim($rawPhone);
    }

    private function generateUniqueReferralCode(string $username): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', substr($username, 0, 4)));
        if (strlen($prefix) < 3) {
            $prefix = 'REF';
        }

        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix . random_int(1000, 9999);
            if (!Schema::hasColumn('users', 'referral_code')) {
                return $candidate;
            }
            if (!User::where('referral_code', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'REF' . strtoupper(Str::random(6));
    }

    private function sendPushNotification(User $targetUser, string $title, string $message, array $meta = []): void
    {
        try {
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

            $tokens = [];
            foreach (['fcm_token', 'device_token', 'push_token', 'onesignal_player_id'] as $tokCol) {
                if (isset($targetUser->{$tokCol}) && trim((string) $targetUser->{$tokCol}) !== '') {
                    $tokens[] = trim((string) $targetUser->{$tokCol});
                }
            }

            $tokens = array_values(array_unique(array_filter($tokens)));
            if (empty($tokens)) {
                return;
            }

            $fcmServerKey = (string) (config('services.fcm.server_key') ?? env('FCM_SERVER_KEY', ''));
            if ($fcmServerKey !== '') {
                Http::timeout(5)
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
                        'data'             => $meta,
                    ]);
            }
        } catch (\Throwable $e) {
            Log::warning('AddUser notification failed: ' . $e->getMessage());
        }
    }

    private function resolveAddUserViewName(): string
    {
        if (view()->exists('user.Add-user.index')) {
            return 'user.Add-user.index';
        }
        if (view()->exists('user.add-user.index')) {
            return 'user.add-user.index';
        }
        return 'user.Add-user.index';
    }

    public function index(Request $request)
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $branding = $this->resolveBranding();
        $hierarchy = $this->resolveHierarchy($user);
        $prefillRef = trim((string) $request->query('ref', ''));

        return view($this->resolveAddUserViewName(), [
            'user'          => $user,
            'siteName'      => $branding['siteName'],
            'logoUrl'       => $branding['logoUrl'],
            'creatorLevel'  => $hierarchy['creatorLevel'],
            'allowedLevels' => $hierarchy['allowedLevels'],
            'prefillRef'    => $prefillRef,
        ]);
    }

    public function checkAvailability(Request $request)
    {
        $username = ltrim(trim((string) $request->query('username', '')), '@');
        $refCode = trim((string) $request->query('ref', ''));

        $response = [
            'username_available' => null,
            'username_message'   => '',
            'ref_valid'          => null,
            'ref_message'        => '',
        ];

        if ($username !== '') {
            $exists = User::whereRaw('LOWER(username) = ?', [mb_strtolower($username)])->exists();
            $response['username_available'] = !$exists;
            $response['username_message'] = $exists
                ? 'এই ইউজারনেমটি ইতিমধ্যে ব্যবহৃত হয়েছে!'
                : 'ইউজারনেমটি ব্যবহারযোগ্য (Available)';
        }

        if ($refCode !== '') {
            $refUser = $this->findReferrerByCodeOrLink($refCode);
            if ($refUser) {
                $label = $refUser->username ?: ($refUser->name ?: ('User #' . $refUser->id));
                $response['ref_valid'] = true;
                $response['ref_message'] = 'Valid Reference: @' . $label . ' (Bonus Active)';
            } else {
                $response['ref_valid'] = false;
                $response['ref_message'] = 'Invalid Referral Code / Link (কোনো বোনাস যুক্ত হবে না)';
            }
        }

        return response()->json($response);
    }

    public function store(Request $request)
    {
        /** @var User $authUser */
        $authUser = Auth::guard('web')->user();
        $hierarchy = $this->resolveHierarchy($authUser);
        $allowedLevels = $hierarchy['allowedLevels'];

        if (empty($allowedLevels)) {
            return back()->withInput()->with('error', 'আপনার বর্তমান লেভেল (' . $hierarchy['creatorLevel']['name'] . ') থেকে নতুন কোনো অ্যাকাউন্ট খোলার অনুমতি নেই।');
        }

        $validated = $request->validate([
            'username'      => ['required', 'string', 'min:3', 'max:50', 'alpha_dash'],
            'email'         => ['required', 'email', 'max:150'],
            'phone'         => ['required', 'string', 'min:10', 'max:20'],
            'name'          => ['required', 'string', 'min:2', 'max:120'],
            'nid'           => ['nullable', 'string', 'max:50'],
            'dob'           => ['nullable', 'date'],
            'password'      => ['required', 'string', 'min:6', 'max:100'],
            'pin'           => ['required', 'digits_between:4,6'],
            'my_pin'        => ['required', 'string', 'min:4', 'max:6'],
            'level_id'      => ['required'],
            'referral_code' => ['nullable', 'string', 'max:255'],
        ], [
            'username.required'   => 'নতুন ইউজারের Username দিন।',
            'username.alpha_dash' => 'Username-এ শুধু ইংরেজি অক্ষর, সংখ্যা, ড্যাশ বা আন্ডারস্কোর ব্যবহার করুন।',
            'email.required'      => 'সঠিক Email address দিন।',
            'phone.required'      => 'Mobile number দিন।',
            'name.required'       => 'Full Name দিন।',
            'password.required'   => 'Password দিন (সর্বনিম্ন ৬ অক্ষর)।',
            'pin.required'        => 'নতুন ইউজারের ৪-৬ সংখ্যার PIN দিন।',
            'pin.digits_between'  => 'নতুন ইউজারের PIN অবশ্যই ৪ থেকে ৬ সংখ্যার হতে হবে।',
            'my_pin.required'     => 'আপনার নিজের Security PIN (My PIN) দিন।',
            'level_id.required'   => 'অ্যাকাউন্ট লেভেল সিলেক্ট করুন।',
        ]);

        if (!$this->verifyPin($authUser, (string) $validated['my_pin'])) {
            return back()->withInput()->with('error', 'আপনার দেওয়া My PIN ভুল হয়েছে! অ্যাকাউন্ট তৈরি বাতিল করা হয়েছে।');
        }

        $selectedLevel = null;
        $requestedLevelKey = (string) $validated['level_id'];
        foreach ($allowedLevels as $lvl) {
            if (
                (string) $lvl['id'] === $requestedLevelKey
                || $lvl['key'] === $this->normalizeLevelKey($requestedLevelKey)
            ) {
                $selectedLevel = $lvl;
                break;
            }
        }

        if (!$selectedLevel || (int) $selectedLevel['rank'] <= (int) $hierarchy['creatorLevel']['rank']) {
            return back()->withInput()->with('error', 'আপনি শুধুমাত্র আপনার নিজের লেভেলের নিচের অ্যাকাউন্ট খুলতে পারবেন! সমান বা উপরের লেভেল খোলা যাবে না।');
        }

        $cleanUsername = ltrim(trim((string) $validated['username']), '@');
        $cleanEmail = strtolower(trim((string) $validated['email']));
        $normalizedPhone = $this->normalizePhone((string) $validated['phone']);

        if (User::whereRaw('LOWER(username) = ?', [mb_strtolower($cleanUsername)])->exists()) {
            return back()->withInput()->with('error', 'এই Username ইতিমধ্যে ব্যবহার করা হয়েছে! অন্য Username দিন।');
        }

        if (User::whereRaw('LOWER(email) = ?', [$cleanEmail])->exists()) {
            return back()->withInput()->with('error', 'এই Email address দিয়ে ইতিমধ্যে অ্যাকাউন্ট খোলা আছে!');
        }

        if (Schema::hasColumn('users', 'phone')) {
            $localPhone = str_starts_with($normalizedPhone, '880') ? ('0' . substr($normalizedPhone, 3)) : $normalizedPhone;
            $phoneExists = User::whereIn('phone', array_unique([$normalizedPhone, $localPhone, trim((string) $validated['phone'])]))->exists();
            if ($phoneExists) {
                return back()->withInput()->with('error', 'এই Mobile number দিয়ে ইতিমধ্যে অ্যাকাউন্ট রেজিস্টার্ড আছে!');
            }
        }

        $rawRefInput = trim((string) ($validated['referral_code'] ?? ''));
        $referrerUser = null;
        if ($rawRefInput !== '') {
            $referrerUser = $this->findReferrerByCodeOrLink($rawRefInput);
            if (!$referrerUser) {
                return back()->withInput()->with('error', 'প্রদত্ত Referral Code / Link টি সঠিক বা সক্রিয় নয়! বোনাস ছাড়া খুলতে চাইলে ঘরটি খালি রাখুন।');
            }
        }

        $accountCharge = round((float) $selectedLevel['charge'], 2);
        $referralBonus = ($referrerUser !== null) ? round((float) $selectedLevel['bonus'], 2) : 0.0;

        $createdUserId = null;
        $bonusCreditedTo = null;

        try {
            DB::transaction(function () use (
                $authUser,
                $validated,
                $cleanUsername,
                $cleanEmail,
                $normalizedPhone,
                $selectedLevel,
                $accountCharge,
                $referrerUser,
                $referralBonus,
                &$createdUserId,
                &$bonusCreditedTo
            ) {
                $creator = User::where('id', $authUser->id)->lockForUpdate()->first();
                if (!$creator) {
                    throw new \RuntimeException('তৈরিকারী অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                $creatorMainBal = round((float) ($creator->balance ?? 0), 2);
                if ($creatorMainBal < $accountCharge) {
                    throw new \RuntimeException(
                        'পর্যাপ্ত Main Balance নেই! ' . $selectedLevel['name']
                        . ' অ্যাকাউন্ট খুলতে প্রয়োজন ৳' . number_format($accountCharge, 2)
                        . ' (আপনার Main Balance: ৳' . number_format($creatorMainBal, 2) . ')'
                    );
                }

                $creatorAfterBal = round($creatorMainBal - $accountCharge, 2);
                if ($accountCharge > 0) {
                    DB::table('users')
                        ->where('id', $creator->id)
                        ->update([
                            'balance'    => $creatorAfterBal,
                            'updated_at' => now(),
                        ]);
                }

                $newUserData = [
                    'name'       => trim((string) $validated['name']),
                    'username'   => $cleanUsername,
                    'email'      => $cleanEmail,
                    'password'   => Hash::make((string) $validated['password']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if (Schema::hasColumn('users', 'phone')) {
                    $newUserData['phone'] = $normalizedPhone;
                }
                if (Schema::hasColumn('users', 'pin')) {
                    $newUserData['pin'] = Hash::make((string) $validated['pin']);
                }
                if (Schema::hasColumn('users', 'nid') && !empty($validated['nid'])) {
                    $newUserData['nid'] = trim((string) $validated['nid']);
                } elseif (Schema::hasColumn('users', 'nid_number') && !empty($validated['nid'])) {
                    $newUserData['nid_number'] = trim((string) $validated['nid']);
                }
                if (Schema::hasColumn('users', 'dob') && !empty($validated['dob'])) {
                    $newUserData['dob'] = $validated['dob'];
                } elseif (Schema::hasColumn('users', 'date_of_birth') && !empty($validated['dob'])) {
                    $newUserData['date_of_birth'] = $validated['dob'];
                }

                if (Schema::hasColumn('users', 'status')) {
                    $newUserData['status'] = 'active';
                }
                if (Schema::hasColumn('users', 'is_active')) {
                    $newUserData['is_active'] = 1;
                }
                if (Schema::hasColumn('users', 'email_verified_at')) {
                    $newUserData['email_verified_at'] = now();
                }

                if (Schema::hasColumn('users', 'balance')) {
                    $newUserData['balance'] = 0.00;
                }
                if (Schema::hasColumn('users', 'drive_balance')) {
                    $newUserData['drive_balance'] = 0.00;
                }

                if (Schema::hasColumn('users', 'reseller_level_id') && $selectedLevel['id'] > 0) {
                    $newUserData['reseller_level_id'] = $selectedLevel['id'];
                }
                if (Schema::hasColumn('users', 'level')) {
                    $newUserData['level'] = $selectedLevel['name'];
                }
                if (Schema::hasColumn('users', 'role')) {
                    $newUserData['role'] = $selectedLevel['key'];
                }

                if (Schema::hasColumn('users', 'created_by')) {
                    $newUserData['created_by'] = $creator->id;
                }
                if (Schema::hasColumn('users', 'parent_id')) {
                    $newUserData['parent_id'] = $creator->id;
                }
                if (Schema::hasColumn('users', 'referral_code')) {
                    $newUserData['referral_code'] = $this->generateUniqueReferralCode($cleanUsername);
                }
                if ($referrerUser !== null && Schema::hasColumn('users', 'referred_by')) {
                    $newUserData['referred_by'] = $referrerUser->id;
                }

                $createdUserId = DB::table('users')->insertGetId($newUserData);

                if ($accountCharge > 0 && Schema::hasTable('balance_transfers')) {
                    $feeLog = [
                        'sender_id'   => $creator->id,
                        'receiver_id' => $createdUserId,
                        'amount'      => $accountCharge,
                        'charge'      => 0.00,
                        'source'      => 'main',
                        'note'        => 'Add User Charge (' . $selectedLevel['name'] . ' • @' . $cleanUsername . ')',
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ];
                    if (Schema::hasColumn('balance_transfers', 'status')) {
                        $feeLog['status'] = 'completed';
                    }
                    if (Schema::hasColumn('balance_transfers', 'trx_id')) {
                        $feeLog['trx_id'] = 'AU' . strtoupper(uniqid());
                    }
                    DB::table('balance_transfers')->insert($feeLog);
                }

                if ($referrerUser !== null && $referralBonus > 0) {
                    $lockedReferrer = User::where('id', $referrerUser->id)->lockForUpdate()->first();
                    if ($lockedReferrer) {
                        $refBeforeBal = round((float) ($lockedReferrer->balance ?? 0), 2);
                        $refAfterBal = round($refBeforeBal + $referralBonus, 2);

                        DB::table('users')
                            ->where('id', $lockedReferrer->id)
                            ->update([
                                'balance'    => $refAfterBal,
                                'updated_at' => now(),
                            ]);

                        $bonusCreditedTo = $lockedReferrer;

                        if (Schema::hasTable('balance_transfers')) {
                            $bonusLog = [
                                'sender_id'   => 0,
                                'receiver_id' => $lockedReferrer->id,
                                'amount'      => $referralBonus,
                                'charge'      => 0.00,
                                'source'      => 'main',
                                'note'        => 'Referral Bonus (' . $selectedLevel['name'] . ' • @' . $cleanUsername . ')',
                                'created_at'  => now(),
                                'updated_at'  => now(),
                            ];
                            if (Schema::hasColumn('balance_transfers', 'to_wallet')) {
                                $bonusLog['to_wallet'] = 'main';
                            }
                            if (Schema::hasColumn('balance_transfers', 'status')) {
                                $bonusLog['status'] = 'completed';
                            }
                            if (Schema::hasColumn('balance_transfers', 'trx_id')) {
                                $bonusLog['trx_id'] = 'REF' . strtoupper(uniqid());
                            }
                            DB::table('balance_transfers')->insert($bonusLog);
                        }
                    }
                }
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('AddUser store failed: ' . $e->getMessage());
            return back()->withInput()->with('error', 'নতুন ইউজার তৈরি করা যায়নি। অনুগ্রহ করে আবার চেষ্টা করুন।');
        }

        if ($bonusCreditedTo !== null && $referralBonus > 0) {
            $this->sendPushNotification(
                $bonusCreditedTo,
                'Referral Bonus Credited',
                'নতুন ' . $selectedLevel['name'] . ' ইউজার (@' . $cleanUsername . ') রেফারেন্স কোড ব্যবহার করায় আপনার Main Balance-এ ৳' . number_format($referralBonus, 2) . ' বোনাস যুক্ত হয়েছে।',
                [
                    'type'     => 'referral_bonus',
                    'new_user' => $cleanUsername,
                    'level'    => $selectedLevel['name'],
                    'bonus'    => $referralBonus,
                ]
            );
        }

        $successMsg = 'নতুন ' . $selectedLevel['name'] . ' অ্যাকাউন্ট (@' . $cleanUsername . ') সফলভাবে তৈরি হয়েছে এবং সরাসরি Active করা হয়েছে!';
        if ($accountCharge > 0) {
            $successMsg .= ' (Main Balance থেকে চার্জ কাটা হয়েছে: ৳' . number_format($accountCharge, 2) . ')';
        }
        if ($bonusCreditedTo !== null && $referralBonus > 0) {
            $refName = $bonusCreditedTo->username ?: $bonusCreditedTo->name;
            $successMsg .= ' • রেফারেন্স বোনাস ৳' . number_format($referralBonus, 2) . ' (@' . $refName . ') যুক্ত হয়েছে।';
        }

        return redirect()
            ->route('user.add-user')
            ->with('success', $successMsg);
    }
}
