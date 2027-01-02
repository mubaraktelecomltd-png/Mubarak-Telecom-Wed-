<?php

use App\Http\Controllers\AppPortalController;
use App\Http\Controllers\User\AddMoneyController;
use App\Http\Controllers\User\AddUserController;
use App\Http\Controllers\User\AuthController;
use App\Http\Controllers\User\BkashController;
use App\Http\Controllers\User\DrivePackController;
use App\Http\Controllers\User\FlexiloadController;
use App\Http\Controllers\User\HistoryController;
use App\Http\Controllers\User\MyUsersController;
use App\Http\Controllers\User\NagadController;
use App\Http\Controllers\User\PayBillController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\ReferralController;
use App\Http\Controllers\User\RegularPackController;
use App\Http\Controllers\User\RocketController;
use App\Http\Controllers\User\SendMoneyController;
use App\Models\PaymentGateway;
use App\Models\PersonalPaymentNumber;
use App\Models\ResellerLevel;
use App\Models\User;
use App\Services\AutoAddMoneyService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

if (!function_exists('demo5MaskToken')) {
    /**
     * Mask FCM token for safe logs/API responses (never leak full token).
     */
    function demo5MaskToken(string $token): string
    {
        return strlen($token) <= 16 ? $token : substr($token, 0, 16) . '...';
    }
}

if (!function_exists('demo5NoStoreResponse')) {
    /**
     * Enforce strict private no-store headers on user-specific responses
     * so browsers, Android WebView, LiteSpeed, or CDNs never serve one user's
     * cached history, balance, avatar, redirects, or session page to another user.
     */
    function demo5NoStoreResponse(mixed $response): mixed
    {
        if ($response instanceof HttpResponse) {
            $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', 'Thu, 01 Jan 1970 00:00:00 GMT');
            $response->headers->set('Vary', 'Cookie');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }

        return $response;
    }
}

if (!function_exists('demo5VerifyUserPin')) {
    /**
     * Verify user's stored PIN (supports bcrypt/argon2 hash or legacy plain PIN,
     * with raw DB fallback in case the Eloquent model hides/casts the pin column).
     */
    function demo5VerifyUserPin(?User $user, string $plainPin): bool
    {
        $plainPin = trim($plainPin);
        if ($user === null || $plainPin === '' || strlen($plainPin) > 12) {
            return false;
        }

        $uid = (int) $user->id;
        if ($uid <= 0) {
            return false;
        }

        $storedPin = (string) ($user->pin ?? '');
        if ($storedPin === '') {
            $rawPin = DB::table('users')->where('id', $uid)->value('pin');
            $storedPin = (string) ($rawPin ?? '');
        }

        if ($storedPin === '') {
            return false;
        }

        $info = password_get_info($storedPin);
        if (!empty($info['algo'])) {
            return Hash::check($plainPin, $storedPin);
        }

        return hash_equals($storedPin, $plainPin);
    }
}

if (!function_exists('demo5IsHttpsRequest')) {
    /**
     * Detect HTTPS accurately behind cPanel / Cloudflare reverse proxies.
     */
    function demo5IsHttpsRequest(): bool
    {
        if (app()->bound('request')) {
            /** @var Request $req */
            $req = app('request');
            if ($req->isSecure()) {
                return true;
            }
            $forwarded = strtolower(trim((string) $req->header('X-Forwarded-Proto', '')));
            if ($forwarded === 'https') {
                return true;
            }
        }

        return str_starts_with(strtolower((string) config('app.url', '')), 'https://');
    }
}

if (!function_exists('demo5SiteLinkKeyMap')) {
    /**
     * Canonical mapping of Link & Service slots to real mubkbdto_demo4.site_settings keys.
     *
     * @return array<string, array{type:string, label:string, keys:array<int, string>}>
     */
    function demo5SiteLinkKeyMap(): array
    {
        return [
            'whatsapp' => [
                'type'  => 'whatsapp',
                'label' => 'WhatsApp',
                'keys'  => [
                    'contact_whatsapp',
                    'social_whatsapp',
                    'whatsapp_url',
                    'whatsapp_link',
                    'whatsapp_channel',
                    'whatsapp_number',
                    'whatsapp',
                ],
            ],
            'telegram' => [
                'type'  => 'telegram',
                'label' => 'Telegram',
                'keys'  => [
                    'social_telegram_channel',
                    'contact_telegram',
                    'social_telegram',
                    'telegram_url',
                    'telegram_link',
                    'telegram_channel',
                    'telegram_username',
                    'telegram',
                ],
            ],
            'youtube' => [
                'type'  => 'youtube',
                'label' => 'YouTube',
                'keys'  => [
                    'social_youtube',
                    'contact_youtube',
                    'youtube_url',
                    'youtube_link',
                    'youtube_channel',
                    'youtube',
                ],
            ],
            'shopping' => [
                'type'  => 'url',
                'label' => 'Shopping',
                'keys'  => [
                    'social_shopping',
                    'contact_shopping',
                    'shopping_url',
                    'shop_url',
                    'shopping_link',
                    'shop_link',
                    'shopping_site',
                    'ecommerce_url',
                    'shop_website',
                ],
            ],
            'facebook' => [
                'type'  => 'url',
                'label' => 'Facebook',
                'keys'  => [
                    'social_facebook',
                    'contact_facebook',
                    'facebook_url',
                    'facebook_link',
                    'facebook',
                ],
            ],
            'instagram' => [
                'type'  => 'url',
                'label' => 'Instagram',
                'keys'  => [
                    'social_instagram',
                    'contact_instagram',
                    'instagram_url',
                    'instagram_link',
                    'instagram',
                ],
            ],
            'linkedin' => [
                'type'  => 'url',
                'label' => 'LinkedIn',
                'keys'  => [
                    'social_linkedin',
                    'contact_linkedin',
                    'linkedin_url',
                    'linkedin_link',
                    'linkedin',
                ],
            ],
            'tiktok' => [
                'type'  => 'url',
                'label' => 'TikTok',
                'keys'  => [
                    'social_tiktok',
                    'contact_tiktok',
                    'tiktok_url',
                    'tiktok_link',
                    'tiktok',
                ],
            ],
            'twitter' => [
                'type'  => 'url',
                'label' => 'Twitter / X',
                'keys'  => [
                    'social_twitter',
                    'contact_twitter',
                    'twitter_url',
                    'twitter_link',
                    'twitter',
                    'x_url',
                ],
            ],
        ];
    }
}

if (!function_exists('demo5NormalizeSocialUrl')) {
    /**
     * Normalize & strictly validate external/internal links from site_settings.
     * - Auto-fixes BD WhatsApp numbers missing country code (e.g., https://wa.me/01605568002 -> https://wa.me/8801605568002)
     * - Converts @handles for Telegram / YouTube and bare domains to https://
     * - Blocks unsafe schemes (javascript:, data:, vbscript:, file:, protocol-relative //)
     */
    function demo5NormalizeSocialUrl(?string $raw, string $type = 'url'): ?string
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '' || preg_match('/^\s*(javascript|data|vbscript|file):/i', $val) || str_starts_with($val, '//')) {
            return null;
        }

        if ($type === 'url' && str_starts_with($val, '/')) {
            return url($val);
        }

        if ($type === 'whatsapp') {
            $candidate = preg_match('#^https?://#i', $val) ? $val : 'https://' . ltrim($val, '/');

            // Normalize wa.me numeric URLs (auto-prefix BD 88 on 11-digit 01XXXXXXXXX, strip '+')
            if (preg_match('#^https?://(www\.)?wa\.me/\+?([0-9][0-9\-\s]{8,18})(\?.*)?$#i', $candidate, $m)) {
                $digits = preg_replace('/\D+/', '', $m[2]);
                if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
                    $digits = '88' . $digits;
                }
                if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                    return 'https://wa.me/' . $digits . ($m[3] ?? '');
                }
            }

            if (preg_match('#^https?://#i', $val)) {
                return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
            }

            if (preg_match('#^(wa\.me|api\.whatsapp\.com|chat\.whatsapp\.com|whatsapp\.com)/#i', $val)) {
                return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
            }

            $digits = preg_replace('/\D+/', '', $val);
            if ($digits !== '') {
                if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
                    $digits = '88' . $digits;
                }
                if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                    return 'https://wa.me/' . $digits;
                }
            }

            return null;
        }

        if ($type === 'telegram') {
            if (preg_match('#^https?://#i', $val)) {
                return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
            }
            if (preg_match('#^(t\.me|telegram\.me)/#i', $val)) {
                $candidate = 'https://' . ltrim($val, '/');
                return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
            }
            $handle = ltrim($val, '@');
            if (preg_match('/^[A-Za-z0-9_]{3,64}$/', $handle)) {
                return 'https://t.me/' . $handle;
            }

            return null;
        }

        if ($type === 'youtube') {
            if (preg_match('#^https?://#i', $val)) {
                return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
            }
            if (preg_match('#^(www\.)?(youtube\.com|youtu\.be)/#i', $val)) {
                $candidate = 'https://' . ltrim($val, '/');
                return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
            }
            if (preg_match('/^@[A-Za-z0-9_.\-]{2,64}$/', $val)) {
                return 'https://www.youtube.com/' . $val;
            }

            return null;
        }

        if (preg_match('#^https?://#i', $val)) {
            return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
        }

        if (str_contains($val, '.') && !str_contains($val, ' ')) {
            $candidate = 'https://' . ltrim($val, '/');
            return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
        }

        return null;
    }
}

if (!function_exists('demo5ResolveAllSiteLinks')) {
    /**
     * Load and normalize all live Link & Service URLs from site_settings in a single query.
     *
     * @return array<string, string|null>
     */
    function demo5ResolveAllSiteLinks(): array
    {
        $map = demo5SiteLinkKeyMap();
        $resolved = [];
        foreach (array_keys($map) as $slot) {
            $resolved[$slot] = null;
        }

        if (!Schema::hasTable('site_settings')) {
            return $resolved;
        }

        $allKeys = ['social_bar_enabled'];
        foreach ($map as $meta) {
            foreach ($meta['keys'] as $k) {
                $allKeys[] = $k;
            }
        }

        try {
            $rows = DB::table('site_settings')
                ->whereIn('setting_key', array_values(array_unique($allKeys)))
                ->pluck('setting_value', 'setting_key');
        } catch (\Throwable $e) {
            Log::warning('site_settings link lookup failed', ['error' => $e->getMessage()]);
            return $resolved;
        }

        foreach ($map as $slot => $meta) {
            foreach ($meta['keys'] as $key) {
                if (!isset($rows[$key])) {
                    continue;
                }
                $url = demo5NormalizeSocialUrl((string) $rows[$key], $meta['type']);
                if ($url !== null) {
                    $resolved[$slot] = $url;
                    break;
                }
            }
        }

        return $resolved;
    }
}

if (!function_exists('demo5ResolveSiteLink')) {
    function demo5ResolveSiteLink(array $keys, string $type = 'url'): ?string
    {
        if (!Schema::hasTable('site_settings')) {
            return null;
        }

        try {
            $rows = DB::table('site_settings')
                ->whereIn('setting_key', $keys)
                ->pluck('setting_value', 'setting_key');
        } catch (\Throwable $e) {
            Log::warning('site_settings single link lookup failed', ['error' => $e->getMessage()]);
            return null;
        }

        foreach ($keys as $key) {
            if (!isset($rows[$key])) {
                continue;
            }
            $normalized = demo5NormalizeSocialUrl((string) $rows[$key], $type);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }
}

if (!function_exists('demo5RedirectSiteLink')) {
    function demo5RedirectSiteLink(Request $request, string $slot)
    {
        $map = demo5SiteLinkKeyMap();
        if (!isset($map[$slot])) {
            abort(404);
        }

        $meta = $map[$slot];
        $url = demo5ResolveSiteLink($meta['keys'], $meta['type']);

        if (!$url) {
            $message = $meta['label'] . ' লিংকটি এখনো অ্যাডমিন প্যানেল থেকে সেট করা হয়নি।';
            if ($request->expectsJson() || $request->ajax()) {
                return demo5NoStoreResponse(response()->json([
                    'ok'      => false,
                    'slot'    => $slot,
                    'label'   => $meta['label'],
                    'url'     => null,
                    'message' => $message,
                ], 404));
            }

            return demo5NoStoreResponse(
                redirect()->route('user.dashboard')->with('error', $message)
            );
        }

        if ($request->expectsJson() || $request->ajax()) {
            return demo5NoStoreResponse(response()->json([
                'ok'    => true,
                'slot'  => $slot,
                'label' => $meta['label'],
                'url'   => $url,
            ]));
        }

        return demo5NoStoreResponse(redirect()->away($url));
    }
}

if (!function_exists('demo5ResolveUserAvatarRaw')) {
    /**
     * Read the user's raw avatar path/URL from supported columns safely.
     */
    function demo5ResolveUserAvatarRaw(?object $user): string
    {
        if ($user === null || !isset($user->id) || (int) $user->id <= 0) {
            return '';
        }

        $columns = ['avatar', 'profile_photo_path', 'profile_photo', 'photo', 'image'];
        foreach ($columns as $col) {
            $val = '';
            if (method_exists($user, 'getAttribute')) {
                $val = trim((string) ($user->getAttribute($col) ?? ''));
            } elseif (property_exists($user, $col)) {
                $val = trim((string) ($user->{$col} ?? ''));
            }
            if ($val !== '') {
                return $val;
            }
        }

        try {
            $row = DB::table('users')->where('id', (int) $user->id)->first();
            if ($row) {
                foreach ($columns as $col) {
                    if (property_exists($row, $col)) {
                        $val = trim((string) ($row->{$col} ?? ''));
                        if ($val !== '') {
                            return $val;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Avatar lookup failed', [
                'user_id' => (int) $user->id,
                'error'   => $e->getMessage(),
            ]);
        }

        return '';
    }
}

if (!function_exists('demo5ResolveUserAvatarPath')) {
    /**
     * Resolve a local avatar file inside allowed storage/public roots
     * with strict realpath containment and image-only extensions.
     */
    function demo5ResolveUserAvatarPath(string $raw): ?string
    {
        $clean = trim($raw);
        if ($clean === '' || str_contains($clean, "\0")) {
            return null;
        }

        if (preg_match('#^https?://#i', $clean)) {
            $parsedHost = strtolower((string) parse_url($clean, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url((string) url('/'), PHP_URL_HOST));
            if ($parsedHost === '' || ($appHost !== '' && $parsedHost !== $appHost)) {
                return null;
            }
            $clean = (string) parse_url($clean, PHP_URL_PATH);
        }

        $clean = ltrim(str_replace('\\', '/', $clean), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return null;
        }

        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            return null;
        }

        $storageRoot = realpath(storage_path('app/public'));
        $publicRoot = realpath(public_path());

        $strippedPublic = preg_replace('#^public/#i', '', $clean) ?? $clean;
        $strippedStorage = preg_replace('#^storage/#i', '', $strippedPublic) ?? $strippedPublic;

        $candidates = [];
        if ($storageRoot !== false) {
            $candidates[] = [$storageRoot, $storageRoot . DIRECTORY_SEPARATOR . $strippedStorage];
            $candidates[] = [$storageRoot, $storageRoot . DIRECTORY_SEPARATOR . $clean];
        }
        if ($publicRoot !== false) {
            $candidates[] = [$publicRoot, $publicRoot . DIRECTORY_SEPARATOR . $clean];
            $candidates[] = [$publicRoot, $publicRoot . DIRECTORY_SEPARATOR . $strippedPublic];
            $candidates[] = [$publicRoot, $publicRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . $strippedStorage];
        }

        foreach ($candidates as [$root, $candidate]) {
            $real = @realpath($candidate);
            if ($real === false || !is_file($real)) {
                continue;
            }
            $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if (!str_starts_with($real, $rootPrefix)) {
                continue;
            }
            $realExt = strtolower(pathinfo($real, PATHINFO_EXTENSION));
            if (!in_array($realExt, $allowedExt, true)) {
                continue;
            }
            return $real;
        }

        return null;
    }
}

if (!function_exists('demo5ResolveUserAvatarUrl')) {
    /**
     * Build a reliable HTTPS avatar URL with cache-busting version query.
     * Local files are served through authenticated user.avatar.file so photos
     * render reliably even if cPanel's public/storage symlink is missing.
     */
    function demo5ResolveUserAvatarUrl(?object $user): ?string
    {
        if ($user === null || !isset($user->id) || (int) $user->id <= 0) {
            return null;
        }

        $raw = demo5ResolveUserAvatarRaw($user);
        if ($raw === '') {
            return null;
        }

        if (preg_match('#/(default[-_]?avatar|no[-_]?avatar|placeholder\.(png|jpe?g|webp|svg)|blank\.(png|gif))(\?|$)#i', $raw)) {
            return null;
        }

        $absPath = demo5ResolveUserAvatarPath($raw);
        if ($absPath !== null && Route::has('user.avatar.file')) {
            $version = (string) (@filemtime($absPath) ?: time());
            $url = route('user.avatar.file', ['id' => (int) $user->id, 'v' => $version]);
            if (str_starts_with($url, 'http://') && demo5IsHttpsRequest()) {
                $url = 'https://' . substr($url, 7);
            }
            return strlen($url) <= 512 ? $url : null;
        }

        if (preg_match('#^https://#i', $raw) && strlen($raw) <= 512) {
            $parsedHost = strtolower((string) parse_url($raw, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url((string) url('/'), PHP_URL_HOST));
            if ($parsedHost !== '' && $parsedHost !== $appHost) {
                return $raw;
            }
        }

        return null;
    }
}

if (!function_exists('demo5ApplyUserTokenScope')) {
    /**
     * Scope fcm_tokens queries strictly to user tokens (never touch Admin tokens).
     */
    function demo5ApplyUserTokenScope($query)
    {
        if (Schema::hasColumn('fcm_tokens', 'admin_id')) {
            $query->whereNull('admin_id');
        }
        if (Schema::hasColumn('fcm_tokens', 'is_admin')) {
            $query->where(function ($q) {
                $q->whereNull('is_admin')->orWhere('is_admin', 0);
            });
        }

        return $query;
    }
}

if (!function_exists('demo5BindSingleFcmToken')) {
    /**
     * Core single-token-per-device persistence matching fcm_tokens.
     * Preserves original created_at, protects Admin Web Push tokens on shared
     * browsers/devices, handles cross-user device switching safely, and never
     * stores push notifications in the database.
     *
     * @return array{ok:bool, reused:bool, code:int, message:string, token_prefix?:string}
     */
    function demo5BindSingleFcmToken(User $user, Request $request): array
    {
        $rawToken = (string) ($request->input('fcm_token') ?? $request->input('token') ?? '');
        $token = trim($rawToken);

        if ($token === '' || strlen($token) < 20 || strlen($token) > 512) {
            return [
                'ok'      => false,
                'reused'  => false,
                'code'    => 422,
                'message' => 'Invalid FCM token format.',
            ];
        }

        $platformRaw = strtolower(trim((string) $request->input('platform', 'android')));
        $platform = in_array($platformRaw, ['android', 'ios', 'web', 'app'], true) ? $platformRaw : 'android';

        $deviceIdRaw = trim((string) $request->input('device_id', ''));
        $deviceId = $deviceIdRaw !== '' ? mb_substr($deviceIdRaw, 0, 191) : null;

        $deviceNameRaw = trim((string) $request->input('device_name', ''));
        $deviceName = $deviceNameRaw !== '' ? mb_substr($deviceNameRaw, 0, 191) : null;

        $appVersionRaw = trim((string) $request->input('app_version', ''));
        $appVersion = $appVersionRaw !== '' ? mb_substr($appVersionRaw, 0, 50) : null;

        $hasAdminId = Schema::hasColumn('fcm_tokens', 'admin_id');
        $hasIsAdmin = Schema::hasColumn('fcm_tokens', 'is_admin');

        $now = now();
        $tokenPrefix = demo5MaskToken($token);

        try {
            $reused = DB::transaction(function () use (
                $user,
                $token,
                $platform,
                $deviceId,
                $deviceName,
                $appVersion,
                $hasAdminId,
                $hasIsAdmin,
                $now
            ): bool {
                // Deactivate older active USER tokens belonging to the exact same physical device.
                // Never deactivate Admin Panel Web Push tokens if testing User Panel in same browser.
                if ($deviceId !== null) {
                    $deactivate = DB::table('fcm_tokens')
                        ->where('device_id', $deviceId)
                        ->where('fcm_token', '!=', $token)
                        ->where('is_active', 1);

                    demo5ApplyUserTokenScope($deactivate);

                    $deactivate->update([
                        'is_active'  => 0,
                        'updated_at' => $now,
                    ]);
                }

                $existing = DB::table('fcm_tokens')
                    ->where('fcm_token', $token)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    // Never hijack an Admin token row from user endpoints
                    $isAdminRow = ($hasAdminId && !empty($existing->admin_id))
                        || ($hasIsAdmin && (int) ($existing->is_admin ?? 0) === 1);
                    if ($isAdminRow) {
                        return true;
                    }

                    $sameOwner      = (int) $existing->user_id === (int) $user->id;
                    $sameActive     = (int) $existing->is_active === 1;
                    $samePlatform   = (string) ($existing->platform ?? '') === $platform;
                    $sameDeviceId   = $deviceId === null || ($existing->device_id ?? null) === $deviceId;
                    $sameDeviceName = $deviceName === null || ($existing->device_name ?? null) === $deviceName;
                    $sameVersion    = $appVersion === null || ($existing->app_version ?? null) === $appVersion;
                    $noError        = ($existing->last_error ?? null) === null || $existing->last_error === '';

                    if ($sameOwner && $sameActive && $samePlatform && $sameDeviceId && $sameDeviceName && $sameVersion && $noError) {
                        return true;
                    }

                    DB::table('fcm_tokens')
                        ->where('id', $existing->id)
                        ->update([
                            'user_id'      => $user->id,
                            'platform'     => $platform,
                            'device_id'    => $deviceId ?? $existing->device_id,
                            'device_name'  => $deviceName ?? $existing->device_name,
                            'app_version'  => $appVersion ?? $existing->app_version,
                            'is_active'    => 1,
                            'last_error'   => null,
                            'last_used_at' => $now,
                            'updated_at'   => $now,
                        ]);

                    return false;
                }

                try {
                    DB::table('fcm_tokens')->insert([
                        'user_id'      => $user->id,
                        'fcm_token'    => $token,
                        'platform'     => $platform,
                        'device_id'    => $deviceId,
                        'device_name'  => $deviceName,
                        'app_version'  => $appVersion,
                        'is_active'    => 1,
                        'last_error'   => null,
                        'last_used_at' => $now,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                } catch (QueryException $qe) {
                    if ((string) $qe->getCode() === '23000') {
                        $updateRace = DB::table('fcm_tokens')->where('fcm_token', $token);
                        demo5ApplyUserTokenScope($updateRace);
                        $updateRace->update([
                            'user_id'      => $user->id,
                            'platform'     => $platform,
                            'device_id'    => $deviceId,
                            'device_name'  => $deviceName,
                            'app_version'  => $appVersion,
                            'is_active'    => 1,
                            'last_error'   => null,
                            'last_used_at' => $now,
                            'updated_at'   => $now,
                        ]);
                    } else {
                        throw $qe;
                    }
                }

                return false;
            }, 3);

            $request->session()->put('mubk_synced_fcm_token', hash('sha256', $user->id . '|' . $token));

            return [
                'ok'           => true,
                'reused'       => $reused,
                'code'         => 200,
                'message'      => $reused ? 'FCM token already active (reused).' : 'FCM token registered successfully.',
                'token_prefix' => $tokenPrefix,
            ];
        } catch (\Throwable $e) {
            Log::error('FCM token sync failed', [
                'user_id'      => $user->id,
                'token_prefix' => $tokenPrefix,
                'error'        => $e->getMessage(),
            ]);

            return [
                'ok'      => false,
                'reused'  => false,
                'code'    => 500,
                'message' => 'Unable to sync FCM token.',
            ];
        }
    }
}

if (!function_exists('demo5SaveSingleFcmToken')) {
    function demo5SaveSingleFcmToken(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user('web') ?? Auth::guard('web')->user();
        if (!$user || (int) $user->id <= 0) {
            return demo5NoStoreResponse(response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'Unauthorized',
            ], 401));
        }

        $result = demo5BindSingleFcmToken($user, $request);

        $payload = [
            'status'  => $result['ok'],
            'ok'      => $result['ok'],
            'reused'  => $result['reused'],
            'message' => $result['message'],
        ];
        if (isset($result['token_prefix'])) {
            $payload['token_prefix'] = $result['token_prefix'];
        }

        return demo5NoStoreResponse(response()->json($payload, $result['code']));
    }
}

if (!function_exists('demo5DeactivateFcmToken')) {
    function demo5DeactivateFcmToken(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user('web') ?? Auth::guard('web')->user();
        if (!$user || (int) $user->id <= 0) {
            return demo5NoStoreResponse(response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'Unauthorized',
            ], 401));
        }

        $token = trim((string) ($request->input('fcm_token') ?? $request->input('token') ?? ''));
        $deviceId = trim((string) $request->input('device_id', ''));

        if ($token === '' && $deviceId === '') {
            return demo5NoStoreResponse(response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'fcm_token or device_id is required.',
            ], 422));
        }

        try {
            $query = DB::table('fcm_tokens')->where('user_id', (int) $user->id);
            demo5ApplyUserTokenScope($query);

            if ($token !== '' && $deviceId !== '') {
                $query->where(function ($sub) use ($token, $deviceId) {
                    $sub->where('fcm_token', $token)->orWhere('device_id', $deviceId);
                });
            } elseif ($token !== '') {
                $query->where('fcm_token', $token);
            } else {
                $query->where('device_id', $deviceId);
            }

            $affected = $query->update([
                'is_active'  => 0,
                'updated_at' => now(),
            ]);

            $request->session()->forget('mubk_synced_fcm_token');

            return demo5NoStoreResponse(response()->json([
                'status'      => true,
                'ok'          => true,
                'deactivated' => $affected,
                'message'     => 'FCM token deactivated.',
            ]));
        } catch (\Throwable $e) {
            Log::warning('FCM token deactivation failed', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);

            return demo5NoStoreResponse(response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'Unable to deactivate FCM token.',
            ], 500));
        }
    }
}

if (!function_exists('demo5DashboardPlaceholder')) {
    function demo5DashboardPlaceholder(Request $request, string $moduleTitle, string $routeName)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return demo5NoStoreResponse(response()->json([
                'ok'      => true,
                'module'  => $moduleTitle,
                'route'   => $routeName,
                'message' => $moduleTitle . ' মডিউল শীঘ্রই যুক্ত করা হচ্ছে।',
            ]));
        }

        return demo5NoStoreResponse(
            redirect()
                ->route('user.dashboard')
                ->with('info', $moduleTitle . ' মডিউলটি প্রস্তুত করা হচ্ছে।')
        );
    }
}

// =========================================================================
// Share resolved $authAvatarUrl & $liveSiteLinks with all user.* views
// (Memoized per request — at most 1 query each)
// =========================================================================
View::composer('user.*', function ($view) {
    if (app()->runningInConsole() || !app()->bound('request')) {
        return;
    }

    /** @var Request $request */
    $request = app('request');

    if ($request->attributes->has('_demo5_auth_avatar_url')) {
        $avatarUrl = $request->attributes->get('_demo5_auth_avatar_url');
    } else {
        $authUser = Auth::guard('web')->user();
        $avatarUrl = $authUser ? demo5ResolveUserAvatarUrl($authUser) : null;
        $request->attributes->set('_demo5_auth_avatar_url', $avatarUrl);
    }

    if ($request->attributes->has('_demo5_live_site_links')) {
        $liveSiteLinks = $request->attributes->get('_demo5_live_site_links');
    } else {
        $liveSiteLinks = demo5ResolveAllSiteLinks();
        $request->attributes->set('_demo5_live_site_links', $liveSiteLinks);
    }

    $view->with('authAvatarUrl', $avatarUrl);
    $view->with('liveSiteLinks', $liveSiteLinks);
});

// =========================================================================
// Firebase Cloud Messaging Web Push Service Worker (MUST live at domain root)
// Works for Admin Panel background push notifications even when Chrome is closed.
// Reads public Web SDK config strictly from config/firebase.php (.env).
// =========================================================================
Route::get('/firebase-messaging-sw.js', function () {
    $cfg = [
        'apiKey'            => (string) config('firebase.web.api_key', ''),
        'authDomain'        => (string) config('firebase.web.auth_domain', ''),
        'projectId'         => (string) config('firebase.web.project_id', config('firebase.project_id', '')),
        'storageBucket'     => (string) config('firebase.web.storage_bucket', ''),
        'messagingSenderId' => (string) config('firebase.web.messaging_sender_id', ''),
        'appId'             => (string) config('firebase.web.app_id', ''),
    ];

    $iconPath = ltrim((string) config('firebase.web.icon_path', 'images/logo.png'), '/');
    $iconUrl  = demo5IsHttpsRequest() ? secure_asset($iconPath) : asset($iconPath);

    $jsonFlags  = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
    $cfgJson    = json_encode($cfg, $jsonFlags);
    $iconJson   = json_encode($iconUrl, $jsonFlags);
    $originJson = json_encode(rtrim(url('/'), '/'), $jsonFlags);

    $js = <<<JS
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js');

const firebaseCfg = {$cfgJson};
const defaultIcon = {$iconJson};
const appOrigin = {$originJson};

function safeTargetUrl(raw) {
    try {
        const parsed = new URL(raw || '/admin/pending-requests', appOrigin);
        if (parsed.origin === appOrigin) {
            return parsed.href;
        }
    } catch (_) {}
    return appOrigin + '/admin/pending-requests';
}

if (firebaseCfg.apiKey && firebaseCfg.messagingSenderId && firebaseCfg.appId) {
    firebase.initializeApp(firebaseCfg);
    const messaging = firebase.messaging();

    messaging.onBackgroundMessage(function (payload) {
        const n = (payload && payload.notification) || {};
        const d = (payload && payload.data) || {};

        const title = n.title || d.title || 'New Alert';
        const body = n.body || d.body || 'New pending request in Admin Panel.';
        const targetUrl = safeTargetUrl(d.url || '/admin/pending-requests');
        const reqKey = d.request_type ? (d.request_type + '-' + (d.request_id || Date.now())) : ('alert-' + Date.now());

        return self.registration.showNotification(title, {
            body: body,
            icon: n.icon || defaultIcon,
            badge: n.badge || defaultIcon,
            tag: 'adm-' + reqKey,
            renotify: true,
            requireInteraction: true,
            vibrate: [200, 100, 200],
            data: { url: targetUrl },
        });
    });
}

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    const targetUrl = safeTargetUrl(event.notification.data && event.notification.data.url);

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            for (const client of clientList) {
                if (client.url.startsWith(appOrigin + '/admin') && 'focus' in client) {
                    if ('navigate' in client) {
                        client.navigate(targetUrl);
                    }
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});
JS;

    return response($js, 200, [
        'Content-Type'           => 'application/javascript; charset=utf-8',
        'Service-Worker-Allowed' => '/',
        'Cache-Control'          => 'no-cache, no-store, must-revalidate, max-age=0',
    ]);
})->name('firebase.sw');

// =========================================================================
// Login Route Alias & Public Referral Invite Redirect
// =========================================================================
Route::get('/login', fn () => redirect()->route('user.login'))->name('login');

Route::get('/ref/{code}', function (Request $request, string $code) {
    $clean = strtoupper(trim($code));
    $request->session()->put('pending_ref_code', $clean);
    return redirect()->route('user.register', ['ref' => $clean]);
})->where('code', '[A-Za-z0-9_\-]{3,40}')->name('referral.invite');

// Authenticated API alias for Android WebView token sync
Route::post('/api/fcm-token', fn (Request $request) => demo5SaveSingleFcmToken($request))
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware(['auth:web', 'throttle:30,1'])
    ->name('api.fcm-token.store');

// =========================================================================
// Public Pages
// =========================================================================
Route::get('/', fn () => view('user.home'))->name('home');
Route::get('/about', fn () => view('user.pages.about'))->name('about');
Route::get('/contact', fn () => view('user.pages.contact'))->name('contact');

// =========================================================================
// Play-Store Style User App Download Portal (/uaer-apps & /app)
// =========================================================================
Route::prefix('uaer-apps')->name('user.uaer-apps.')->group(function () {
    Route::get('/', [AppPortalController::class, 'show'])->name('portal');
    Route::get('/download', [AppPortalController::class, 'download'])->name('download');
    Route::post('/review', [AppPortalController::class, 'storeReview'])
        ->middleware('throttle:10,1')
        ->name('review');
    Route::get('/check-update', [AppPortalController::class, 'checkUpdate'])->name('check-update');
});

Route::prefix('app')->name('user.app.')->group(function () {
    Route::get('/', [AppPortalController::class, 'show'])->name('portal');
    Route::get('/download', [AppPortalController::class, 'download'])->name('download');
    Route::post('/review', [AppPortalController::class, 'storeReview'])
        ->middleware('throttle:10,1')
        ->name('review');
    Route::get('/check-update', [AppPortalController::class, 'checkUpdate'])->name('check-update');
});

// =========================================================================
// User Portal Routes (/user)
// =========================================================================
Route::prefix('user')->name('user.')->group(function () {

    // ---------------------------------------------------------------------
    // Authentication, PIN Verify, Fingerprint & Registration Routes
    // ---------------------------------------------------------------------
    Route::get('/login', fn (Request $request) => demo5NoStoreResponse(app(AuthController::class)->showLoginForm($request)))
        ->name('login');

    Route::post('/login', function (Request $request) {
        $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id', 'mubk_synced_fcm_token']);
        $response = app(AuthController::class)->login($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return demo5NoStoreResponse($response);
    })->middleware('throttle:15,1')->name('login.submit');

    Route::get('/pin-verify', fn (Request $request) => demo5NoStoreResponse(app(AuthController::class)->showPinVerifyForm($request)))
        ->name('pin.verify');

    Route::post('/pin-verify', function (Request $request) {
        $response = app(AuthController::class)->verifyPin($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return demo5NoStoreResponse($response);
    })->middleware('throttle:15,1')->name('pin.verify.submit');

    Route::get('/quick-pin-login', fn (Request $request) => demo5NoStoreResponse(app(AuthController::class)->showPinVerifyForm($request)))
        ->name('login.quick-pin.form');

    Route::post('/quick-pin-login', function (Request $request) {
        $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id', 'mubk_synced_fcm_token']);
        $response = app(AuthController::class)->quickPinLogin($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return demo5NoStoreResponse($response);
    })->middleware('throttle:15,1')->name('login.quick-pin');

    Route::post('/fingerprint-login', function (Request $request) {
        $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id', 'mubk_synced_fcm_token']);
        $response = app(AuthController::class)->biometricLogin($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return demo5NoStoreResponse($response);
    })->middleware('throttle:15,1')->name('login.fingerprint');

    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:15,1')
        ->name('register.submit');

    // =====================================================================
    // Authenticated User Dashboard & All Module Routes (Strictly auth:web)
    // =====================================================================
    Route::middleware('auth:web')->group(function () {

        Route::post('/biometric/register', [AuthController::class, 'registerBiometric'])
            ->middleware('throttle:10,1')
            ->name('biometric.register');

        // -----------------------------------------------------------------
        // Secure User Avatar Serving & Live Avatar Info API (Android + Web)
        // Works on cPanel even if public/storage symlink is missing/broken.
        // -----------------------------------------------------------------
        Route::get('/avatar-file/{id?}', function (Request $request, ?int $id = null) {
            /** @var User|null $authUser */
            $authUser = Auth::guard('web')->user();
            if (!$authUser || (int) $authUser->id <= 0) {
                abort(401);
            }

            // Strict ownership check: only serve the logged-in user's own avatar
            $targetId = $id ?? (int) $authUser->id;
            if ((int) $authUser->id !== (int) $targetId) {
                abort(403);
            }

            $raw = demo5ResolveUserAvatarRaw($authUser);
            if ($raw === '') {
                abort(404);
            }

            $absPath = demo5ResolveUserAvatarPath($raw);
            if ($absPath === null) {
                abort(404);
            }

            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            $extMimeMap = [
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png'  => 'image/png',
                'webp' => 'image/webp',
                'gif'  => 'image/gif',
            ];
            $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
            $mime = $extMimeMap[$ext] ?? '';

            if (function_exists('finfo_open')) {
                $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo !== false) {
                    $detected = @finfo_file($finfo, $absPath);
                    @finfo_close($finfo);
                    if (is_string($detected) && in_array($detected, $allowedMimes, true)) {
                        $mime = $detected;
                    } else {
                        abort(404);
                    }
                }
            }

            if ($mime === '' || !in_array($mime, $allowedMimes, true)) {
                abort(404);
            }

            $mtime = @filemtime($absPath) ?: time();
            $size = @filesize($absPath) ?: 0;
            $etag = '"' . sha1($authUser->id . '|' . $absPath . '|' . $mtime . '|' . $size) . '"';

            if (trim((string) $request->header('If-None-Match', '')) === $etag) {
                return response('', 304, [
                    'ETag'                   => $etag,
                    'Vary'                   => 'Cookie',
                    'Cache-Control'          => 'private, max-age=3600, must-revalidate',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }

            return response()->file($absPath, [
                'Content-Type'           => $mime,
                'ETag'                   => $etag,
                'Vary'                   => 'Cookie',
                'Last-Modified'          => gmdate('D, d M Y H:i:s', $mtime) . ' GMT',
                'Cache-Control'          => 'private, max-age=3600, must-revalidate',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition'    => 'inline',
            ]);
        })->whereNumber('id')->name('avatar.file');

        Route::get('/avatar-info', function () {
            /** @var User|null $authUser */
            $authUser = Auth::guard('web')->user();
            if (!$authUser || (int) $authUser->id <= 0) {
                return demo5NoStoreResponse(response()->json(['ok' => false, 'avatar_url' => null], 401));
            }

            return demo5NoStoreResponse(response()->json([
                'ok'         => true,
                'avatar_url' => demo5ResolveUserAvatarUrl($authUser),
                'name'       => (string) ($authUser->name ?? $authUser->username ?? ''),
            ]));
        })->middleware('throttle:60,1')->name('avatar.info');

        // -----------------------------------------------------------------
        // Single-Token FCM Sync (Zero DB Notification Writes)
        // -----------------------------------------------------------------
        Route::post('/fcm-token', fn (Request $request) => demo5SaveSingleFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('fcm-token.store');

        Route::get('/fcm-token/status', function (Request $request) {
            /** @var User|null $user */
            $user = $request->user('web') ?? Auth::guard('web')->user();
            if (!$user || (int) $user->id <= 0) {
                return demo5NoStoreResponse(response()->json(['status' => false, 'active' => false], 401));
            }

            $query = DB::table('fcm_tokens')
                ->where('user_id', (int) $user->id)
                ->where('is_active', 1);
            demo5ApplyUserTokenScope($query);

            $row = $query
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->first(['fcm_token', 'platform', 'device_id', 'app_version', 'last_used_at']);

            return demo5NoStoreResponse(response()->json([
                'status'       => true,
                'active'       => $row !== null,
                'token_prefix' => $row ? demo5MaskToken((string) $row->fcm_token) : null,
                'platform'     => $row->platform ?? null,
                'device_id'    => $row->device_id ?? null,
                'app_version'  => $row->app_version ?? null,
                'last_used_at' => $row->last_used_at ?? null,
            ]));
        })->name('fcm-token.status');

        Route::post('/fcm-token/deactivate', fn (Request $request) => demo5DeactivateFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('fcm-token.deactivate');

        Route::post('/device/fcm-token', fn (Request $request) => demo5SaveSingleFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('device.fcm-token.store');

        Route::delete('/device/fcm-token', fn (Request $request) => demo5DeactivateFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('device.fcm-token.destroy');

        // -----------------------------------------------------------------
        // 0. Dashboard Main View (/user/dashboard) — Always Fresh, No-Store
        // -----------------------------------------------------------------
        Route::get('/dashboard', function (Request $request) {
            $authUser = Auth::guard('web')->user();
            if (!$authUser || (int) $authUser->id <= 0) {
                return redirect()->route('user.login');
            }

            if (!$request->session()->get('dashboard_pin_verified', false)) {
                $request->session()->put('pending_pin_user_id', (int) $authUser->id);
                return demo5NoStoreResponse(redirect()->route('user.pin.verify'));
            }

            $orderCol = Schema::hasColumn('reseller_levels', 'sort_order') ? 'sort_order' : 'rank_order';
            $freshUser = $authUser->fresh();
            $avatarUrl = null;

            if ($freshUser) {
                $rawRow = DB::table('users')->where('id', (int) $freshUser->id)->first();
                if ($rawRow) {
                    foreach ([
                        'balance',
                        'drive_balance',
                        'bank_balance',
                        'avatar',
                        'profile_photo_path',
                        'profile_photo',
                        'photo',
                        'image',
                        'referral_code',
                        'ref_code',
                    ] as $col) {
                        if (property_exists($rawRow, $col)) {
                            $freshUser->setAttribute($col, $rawRow->{$col});
                        }
                    }
                }
                $avatarUrl = demo5ResolveUserAvatarUrl($freshUser);
                $freshUser->setAttribute('avatar_url', $avatarUrl);
                $request->attributes->set('_demo5_auth_avatar_url', $avatarUrl);
            }

            $liveSiteLinks = demo5ResolveAllSiteLinks();
            $request->attributes->set('_demo5_live_site_links', $liveSiteLinks);

            return demo5NoStoreResponse(response()->view('user.dashboard.index', [
                'user'            => $freshUser,
                'avatarUrl'       => $avatarUrl,
                'liveSiteLinks'   => $liveSiteLinks,
                'levels'          => ResellerLevel::where('status', true)->orderBy($orderCol, 'asc')->orderBy('id', 'asc')->get(),
                'gateways'        => PaymentGateway::where('status', true)->orderBy('id', 'asc')->get(),
                'personalNumbers' => PersonalPaymentNumber::active()->orderBy('id', 'asc')->get(),
            ]));
        })->name('dashboard');

        // -----------------------------------------------------------------
        // 0.1 Live Wallet Balance API (/user/live-balance)
        // -----------------------------------------------------------------
        Route::get('/live-balance', function () {
            $user = Auth::guard('web')->user();
            if (!$user || (int) $user->id <= 0) {
                return demo5NoStoreResponse(response()->json(['ok' => false, 'message' => 'Unauthenticated'], 401));
            }

            $row = DB::table('users')->where('id', (int) $user->id)->first();

            $main       = ($row && property_exists($row, 'balance')) ? round((float) ($row->balance ?? 0), 2) : 0.00;
            $drive      = ($row && property_exists($row, 'drive_balance')) ? round((float) ($row->drive_balance ?? 0), 2) : 0.00;
            $hasBankCol = $row !== null && property_exists($row, 'bank_balance');
            $bank       = $hasBankCol ? round((float) ($row->bank_balance ?? 0), 2) : 0.00;

            return demo5NoStoreResponse(response()->json([
                'ok'            => true,
                'main'          => '৳ ' . number_format($main, 2),
                'bank'          => '৳ ' . number_format($bank, 2),
                'drive'         => '৳ ' . number_format($drive, 2),
                'main_raw'      => $main,
                'bank_raw'      => $bank,
                'drive_raw'     => $drive,
                'balance'       => $main,
                'drive_balance' => $drive,
                'bank_balance'  => $bank,
                'has_bank_col'  => $hasBankCol,
            ]));
        })->name('live-balance');

        // User Panel Navigation Pages
        Route::get('/services', fn () => demo5NoStoreResponse(response()->view('user.services.index')))->name('services');
        Route::get('/tally-khata', fn () => demo5NoStoreResponse(response()->view('user.tally-khata.index')))->name('tally-khata');

        // Dashboard & Service PIN Verification APIs
        Route::post('/verify-dashboard-pin', function (Request $request) {
            $request->validate([
                'pin' => ['required', 'string', 'min:4', 'max:6'],
            ]);

            /** @var User|null $user */
            $user = Auth::guard('web')->user();

            if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                return demo5NoStoreResponse(response()->json([
                    'verified' => false,
                    'message'  => 'ভুল Security PIN দিয়েছেন! সঠিক PIN দিন।',
                ], 422));
            }

            $request->session()->put('dashboard_pin_verified', true);
            $request->session()->forget('pending_pin_user_id');

            return demo5NoStoreResponse(response()->json(['verified' => true]));
        })->middleware('throttle:20,1')->name('dashboard.pin.verify');

        Route::post('/verify-request-pin', function (Request $request) {
            $request->validate([
                'pin'     => ['required', 'string', 'min:4', 'max:6'],
                'service' => ['nullable', 'string', 'max:100'],
            ]);

            /** @var User|null $user */
            $user = Auth::guard('web')->user();

            if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                return demo5NoStoreResponse(response()->json([
                    'verified' => false,
                    'message'  => 'ভুল PIN! সঠিক Security PIN দিন।',
                ], 422));
            }

            return demo5NoStoreResponse(response()->json(['verified' => true]));
        })->middleware('throttle:20,1')->name('request.pin.verify');

        // Reseller Level Upgrade (Atomic lockForUpdate inside DB::transaction + PIN throttle)
        Route::post('/upgrade-level', function (Request $request) {
            $request->validate([
                'reseller_level_id' => ['required', 'integer', 'min:1'],
                'pin'               => ['required', 'string', 'min:4', 'max:6'],
            ]);

            /** @var User|null $user */
            $user = Auth::guard('web')->user();

            if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                return back()->with('error', 'ভুল Security PIN দিয়েছেন! লেভেল আপডেট হয়নি।');
            }

            $targetLevel = DB::table('reseller_levels')->where('id', (int) $request->reseller_level_id)->first();
            if (!$targetLevel) {
                return back()->with('error', 'নির্বাচিত লেভেলটি পাওয়া যায়নি।');
            }

            $charge = round(max(0.0, (float) ($targetLevel->registration_fee ?? 0)), 2);

            $outcome = DB::transaction(function () use ($user, $targetLevel, $charge) {
                $lockedUser = DB::table('users')
                    ->where('id', (int) $user->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedUser) {
                    return ['ok' => false, 'message' => 'অ্যাকাউন্ট পাওয়া যায়নি।'];
                }

                if ((int) ($lockedUser->reseller_level_id ?? 0) === (int) $targetLevel->id) {
                    return ['ok' => false, 'message' => 'আপনি ইতিমধ্যেই এই লেভেলে Active আছেন।'];
                }

                $currentBalance = (float) ($lockedUser->balance ?? 0);
                if ($charge > 0 && $currentBalance < $charge) {
                    return [
                        'ok'      => false,
                        'message' => 'পর্যাপ্ত Main Balance নেই! প্রয়োজন: ৳' . number_format($charge, 2),
                    ];
                }

                if ($charge > 0) {
                    $affected = DB::table('users')
                        ->where('id', (int) $lockedUser->id)
                        ->where('balance', '>=', $charge)
                        ->decrement('balance', $charge);

                    if ($affected === 0) {
                        return [
                            'ok'      => false,
                            'message' => 'পর্যাপ্ত Main Balance নেই! প্রয়োজন: ৳' . number_format($charge, 2),
                        ];
                    }
                }

                DB::table('users')
                    ->where('id', (int) $lockedUser->id)
                    ->update([
                        'reseller_level_id' => $targetLevel->id,
                        'updated_at'        => now(),
                    ]);

                return [
                    'ok'      => true,
                    'message' => 'অভিনন্দন! আপনার অ্যাকাউন্ট ' . strtoupper((string) $targetLevel->name) . ' লেভেলে আপডেট হয়েছে।',
                ];
            });

            return $outcome['ok']
                ? back()->with('success', $outcome['message'])
                : back()->with('error', $outcome['message']);
        })->middleware('throttle:10,1')->name('level.upgrade');


        // =================================================================
        // SECTION 1: Wallet & User Management Icons
        // =================================================================
        Route::get('/add-money', [AddMoneyController::class, 'index'])->name('add-money');

        Route::post('/add-money', function (Request $request) {
            $mergeData = [];

            if ($request->filled('payment_method') && !$request->filled('add_method')) {
                $rawMethod = strtolower(trim((string) $request->input('payment_method')));
                $mergeData['add_method'] = str_starts_with($rawMethod, 'personal') ? 'personal' : 'gateway';

                if (!$request->filled('provider')) {
                    if (str_contains($rawMethod, 'nagad')) {
                        $mergeData['provider'] = 'nagad';
                    } elseif (str_contains($rawMethod, 'rocket')) {
                        $mergeData['provider'] = 'rocket';
                    } else {
                        $mergeData['provider'] = 'bkash';
                    }
                }
            }

            if ($request->filled('wallet_type')) {
                $wt = strtolower(trim((string) $request->input('wallet_type')));
                $mergeData['wallet_type'] = in_array($wt, ['drive', 'main'], true) ? $wt : 'main';
            }

            if (!empty($mergeData)) {
                $request->merge($mergeData);
            }

            if ($request->filled('pin')) {
                /** @var User|null $user */
                $user = Auth::guard('web')->user();
                if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                    return back()->withInput()->with('error', 'ভুল Security PIN দিয়েছেন! Add Balance বাতিল হয়েছে।');
                }
            }

            return app(AddMoneyController::class)->initiate($request, app(AutoAddMoneyService::class));
        })->middleware('throttle:15,1')->name('add-money.submit');

        Route::post('/add-money/initiate', [AddMoneyController::class, 'initiate'])
            ->middleware('throttle:15,1')
            ->name('add-money.initiate');
        Route::get('/add-money/verify/{ref}', [AddMoneyController::class, 'verify'])
            ->middleware('throttle:30,1')
            ->name('add-money.verify');

        Route::get('/send-money', [SendMoneyController::class, 'index'])->name('send-money');
        Route::post('/send-money', [SendMoneyController::class, 'store'])
            ->middleware('throttle:15,1')
            ->name('send-money.store');
        Route::get('/check-username', [SendMoneyController::class, 'checkUsername'])
            ->middleware('throttle:40,1')
            ->name('check-username');

        Route::get('/add-user', [AddUserController::class, 'index'])->name('add-user');
        Route::post('/add-user', [AddUserController::class, 'store'])
            ->middleware('throttle:15,1')
            ->name('add-user.store');
        Route::get('/add-user/check', [AddUserController::class, 'checkAvailability'])
            ->middleware('throttle:40,1')
            ->name('add-user.check');

        Route::get('/my-users', [MyUsersController::class, 'index'])->name('my-users');
        Route::get('/users', [MyUsersController::class, 'index'])->name('users');
        Route::put('/users/{id}', [MyUsersController::class, 'update'])
            ->whereNumber('id')
            ->middleware('throttle:20,1')
            ->name('users.update');


        // =================================================================
        // SECTION 2: Recharge, Mobile Banking, Unified History & Pay Bill
        // =================================================================
        Route::prefix('flexiload')->name('flexiload.')->group(function () {
            Route::get('/', [FlexiloadController::class, 'index'])->name('index');
            Route::post('/', [FlexiloadController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('store');
            Route::get('/history', [FlexiloadController::class, 'history'])->name('history');
            Route::get('/{id}', [FlexiloadController::class, 'show'])
                ->whereNumber('id')
                ->name('show');
        });

        Route::get('/drive-pack', [DrivePackController::class, 'index'])->name('drive-pack');
        Route::post('/drive-pack', [DrivePackController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('drive-pack.store');

        // Unified History Setup (strictly auth:web + private no-store + IDOR-safe IDs >= 1)
        Route::get('/history', fn (Request $request) => demo5NoStoreResponse(app(HistoryController::class)->index($request)))
            ->name('history');

        Route::prefix('history')->name('history.')->group(function () {
            Route::get('/stats', function (Request $request) {
                $controller = app(HistoryController::class);
                if (method_exists($controller, 'stats')) {
                    return demo5NoStoreResponse($controller->stats($request));
                }
                return demo5NoStoreResponse(response()->json(['ok' => false, 'message' => 'History stats endpoint is not configured yet.'], 501));
            })->middleware('throttle:30,1')->name('stats');

            Route::get('/data', function (Request $request) {
                $controller = app(HistoryController::class);
                if (method_exists($controller, 'data')) {
                    return demo5NoStoreResponse($controller->data($request));
                }
                return demo5NoStoreResponse(response()->json(['ok' => false, 'message' => 'History data endpoint is not configured yet.'], 501));
            })->middleware('throttle:30,1')->name('data');

            Route::get('/export', function (Request $request) {
                $controller = app(HistoryController::class);
                if (method_exists($controller, 'export')) {
                    return demo5NoStoreResponse($controller->export($request));
                }
                return demo5NoStoreResponse(redirect()->route('user.history')->with('info', 'হিস্ট্রি এক্সপোর্ট ফিচারটি শীঘ্রই চালু হবে।'));
            })->middleware('throttle:10,1')->name('export');

            // Canonical category shortcuts matching HistoryController::categories()
            Route::get('/all', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'all'])))->name('all');
            Route::get('/pay-bill', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'pay_bill'])))->name('pay-bill');
            Route::get('/flexiload', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'flexiload'])))->name('flexiload');
            Route::get('/regular-pack', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'regular_pack'])))->name('regular-pack');
            Route::get('/drive-pack', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'drive_pack'])))->name('drive-pack');
            Route::get('/bkash', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'bkash'])))->name('bkash');
            Route::get('/nagad', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'nagad'])))->name('nagad');
            Route::get('/rocket', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'rocket'])))->name('rocket');
            Route::get('/referral', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'referral'])))->name('referral');
            Route::get('/add-money', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'payment'])))->name('add-money');
            Route::get('/send-money', fn () => demo5NoStoreResponse(redirect()->route('user.history', ['category' => 'send_money'])))->name('send-money');

            Route::get('/{type}/{id}/receipt', function (Request $request, string $type, int $id) {
                $controller = app(HistoryController::class);
                if (method_exists($controller, 'receipt')) {
                    return demo5NoStoreResponse($controller->receipt($request, $type, $id));
                }
                if (method_exists($controller, 'show')) {
                    return demo5NoStoreResponse($controller->show($request, $type, $id));
                }
                return demo5NoStoreResponse(redirect()->route('user.history', ['category' => $type]));
            })->where(['type' => '[a-z0-9_\-]+', 'id' => '[1-9][0-9]*'])->name('receipt');

            Route::get('/{type}/{id}', function (Request $request, string $type, int $id) {
                $controller = app(HistoryController::class);
                if (method_exists($controller, 'show')) {
                    return demo5NoStoreResponse($controller->show($request, $type, $id));
                }
                return demo5NoStoreResponse(redirect()->route('user.history', ['category' => $type]));
            })->where(['type' => '[a-z0-9_\-]+', 'id' => '[1-9][0-9]*'])->name('show');
        });

        Route::get('/regular-pack', [RegularPackController::class, 'index'])->name('regular-pack');
        Route::post('/regular-pack', [RegularPackController::class, 'store'])
            ->middleware('throttle:15,1')
            ->name('regular-pack.store');

        // Mobile Banking Modules (no duplicate GET URI collisions; preserves both .bkash and .bkash.index)
        Route::get('/bkash', [BkashController::class, 'index'])->name('bkash');
        Route::prefix('bkash')->name('bkash.')->group(function () {
            Route::get('/index', fn () => redirect()->route('user.bkash'))->name('index');
            Route::post('/store', [BkashController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
        });

        Route::get('/nagad', [NagadController::class, 'index'])->name('nagad');
        Route::prefix('nagad')->name('nagad.')->group(function () {
            Route::get('/index', fn () => redirect()->route('user.nagad'))->name('index');
            Route::post('/store', [NagadController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
        });

        Route::get('/rocket', [RocketController::class, 'index'])->name('rocket');
        Route::prefix('rocket')->name('rocket.')->group(function () {
            Route::get('/index', fn () => redirect()->route('user.rocket'))->name('index');
            Route::post('/store', [RocketController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
        });

        // Pay Bill Module (Manual Queue + Digital Receipt + Auto Pay)
        Route::get('/pay-bill', [PayBillController::class, 'index'])->name('pay-bill');
        Route::prefix('pay-bill')->name('pay-bill.')->group(function () {
            Route::post('/', [PayBillController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
            Route::get('/receipt/{trxId}', [PayBillController::class, 'receipt'])
                ->where('trxId', '[A-Za-z0-9_\-]+')
                ->name('receipt');
            Route::get('/history', fn (Request $request) => demo5NoStoreResponse(app(PayBillController::class)->history($request)))
                ->name('history');
            Route::post('/auto-pay', [PayBillController::class, 'saveAutoPay'])
                ->middleware('throttle:20,1')
                ->name('auto-pay.save');
            Route::delete('/auto-pay/{id}', [PayBillController::class, 'deleteAutoPay'])
                ->whereNumber('id')
                ->name('auto-pay.delete');
        });


        // =================================================================
        // SECTION 3: Link & Service + Social Icons (Live from site_settings)
        // Automatically reflects Admin Panel edits with no-store redirects.
        // =================================================================
        Route::get('/social-links', function () {
            $links = demo5ResolveAllSiteLinks();
            $socialBarEnabled = true;
            if (Schema::hasTable('site_settings')) {
                $flag = DB::table('site_settings')->where('setting_key', 'social_bar_enabled')->value('setting_value');
                if ($flag !== null) {
                    $socialBarEnabled = in_array(strtolower(trim((string) $flag)), ['1', 'true', 'yes', 'on'], true);
                }
            }

            return demo5NoStoreResponse(response()->json([
                'ok'                 => true,
                'social_bar_enabled' => $socialBarEnabled,
                'links'              => $links,
            ]));
        })->middleware('throttle:60,1')->name('social-links');

        Route::get('/whatsapp', fn (Request $r) => demo5RedirectSiteLink($r, 'whatsapp'))->name('whatsapp');
        Route::get('/telegram', fn (Request $r) => demo5RedirectSiteLink($r, 'telegram'))->name('telegram');
        Route::get('/youtube', fn (Request $r) => demo5RedirectSiteLink($r, 'youtube'))->name('youtube');
        Route::get('/shopping', fn (Request $r) => demo5RedirectSiteLink($r, 'shopping'))->name('shopping');
        Route::get('/shop', fn () => demo5NoStoreResponse(redirect()->route('user.shopping')))->name('shop');
        Route::get('/facebook', fn (Request $r) => demo5RedirectSiteLink($r, 'facebook'))->name('facebook');
        Route::get('/instagram', fn (Request $r) => demo5RedirectSiteLink($r, 'instagram'))->name('instagram');
        Route::get('/linkedin', fn (Request $r) => demo5RedirectSiteLink($r, 'linkedin'))->name('linkedin');
        Route::get('/tiktok', fn (Request $r) => demo5RedirectSiteLink($r, 'tiktok'))->name('tiktok');
        Route::get('/twitter', fn (Request $r) => demo5RedirectSiteLink($r, 'twitter'))->name('twitter');


        // =================================================================
        // SECTION 4: Profile, Profile Photo, Referral Code & Security
        // =================================================================
        Route::get('/profile', fn (Request $request) => demo5NoStoreResponse(app(ProfileController::class)->index($request)))
            ->name('profile');
        Route::prefix('profile')->name('profile.')->group(function () {
            Route::put('/', [ProfileController::class, 'update'])
                ->middleware('throttle:15,1')
                ->name('update');
            Route::post('/photo', [ProfileController::class, 'updatePhoto'])
                ->middleware('throttle:10,1')
                ->name('photo.update');
            Route::delete('/photo', [ProfileController::class, 'deletePhoto'])
                ->middleware('throttle:10,1')
                ->name('photo.delete');

            Route::post('/password', function (Request $request) {
                $controller = app(ProfileController::class);
                if (method_exists($controller, 'updatePassword')) {
                    return $controller->updatePassword($request);
                }
                return back()->with('error', 'পাসওয়ার্ড আপডেট ফিচারটি কনফিগার করা হয়নি।');
            })->middleware('throttle:10,1')->name('password');

            Route::post('/pin', function (Request $request) {
                $controller = app(ProfileController::class);
                if (method_exists($controller, 'updatePin')) {
                    return $controller->updatePin($request);
                }
                return back()->with('error', 'PIN আপডেট ফিচারটি কনফিগার করা হয়নি।');
            })->middleware('throttle:10,1')->name('pin');

            Route::delete('/devices/{id}', function (Request $request, int $id) {
                $controller = app(ProfileController::class);
                if (method_exists($controller, 'revokeDevice')) {
                    return $controller->revokeDevice($request, $id);
                }
                return back()->with('error', 'ডিভাইস রিমুভ ফিচারটি কনফিগার করা হয়নি।');
            })->whereNumber('id')->middleware('throttle:15,1')->name('devices.revoke');
        });

        // Referral / Reference Code Module
        Route::get('/referral', fn (Request $request) => demo5NoStoreResponse(app(ReferralController::class)->index($request)))
            ->name('referral');
        Route::get('/reference', fn () => redirect()->route('user.referral'))->name('reference');
        Route::prefix('referral')->name('referral.')->group(function () {
            Route::get('/stats', function (Request $request) {
                $controller = app(ReferralController::class);
                if (method_exists($controller, 'stats')) {
                    return demo5NoStoreResponse($controller->stats($request));
                }
                return demo5NoStoreResponse(response()->json(['ok' => false, 'message' => 'Referral stats not available.'], 404));
            })->middleware('throttle:30,1')->name('stats');

            Route::post('/apply', function (Request $request) {
                $controller = app(ReferralController::class);
                if (method_exists($controller, 'apply')) {
                    return $controller->apply($request);
                }
                return back()->with('error', 'রেফারেল কোড যুক্ত করার মেথড এখনো কনফিগার করা হয়নি।');
            })->middleware('throttle:10,1')->name('apply');

            Route::get('/code', function (Request $request) {
                $controller = app(ReferralController::class);
                if (method_exists($controller, 'codeJson')) {
                    return demo5NoStoreResponse($controller->codeJson($request));
                }
                return demo5NoStoreResponse(response()->json(['ok' => false, 'message' => 'Not configured.'], 404));
            })->name('code');

            Route::post('/generate', function (Request $request) {
                $controller = app(ReferralController::class);
                if (method_exists($controller, 'generate')) {
                    return $controller->generate($request);
                }
                return back()->with('info', 'রেফারেল কোড ইতিমধ্যে সক্রিয় আছে।');
            })->middleware('throttle:5,1')->name('generate');

            Route::get('/history', function (Request $request) {
                $controller = app(ReferralController::class);
                if (method_exists($controller, 'history')) {
                    return demo5NoStoreResponse($controller->history($request));
                }
                return redirect()->route('user.referral');
            })->name('history');
        });

        // Security & Settings Icons (Password & PIN point straight to Profile sections)
        Route::get('/password', fn () => demo5NoStoreResponse(redirect()->to(route('user.profile') . '#password')))->name('password');
        Route::get('/pin', fn () => demo5NoStoreResponse(redirect()->to(route('user.profile') . '#pin')))->name('pin');
        Route::get('/device-lock', fn (Request $r) => demo5DashboardPlaceholder($r, 'Device Lock', 'user.device-lock'))->name('device-lock');
        Route::get('/two-step', fn (Request $r) => demo5DashboardPlaceholder($r, 'Two-Step', 'user.two-step'))->name('two-step');
        Route::get('/support', fn (Request $r) => demo5DashboardPlaceholder($r, 'Support', 'user.support'))->name('support');
        Route::get('/notice', fn (Request $r) => demo5DashboardPlaceholder($r, 'Notice', 'user.notice'))->name('notice');

        // Dashboard-compatible user.security.* aliases
        Route::prefix('security')->name('security.')->group(function () {
            Route::get('/password', fn () => demo5NoStoreResponse(redirect()->route('user.password')))->name('password');
            Route::get('/pin', fn () => demo5NoStoreResponse(redirect()->route('user.pin')))->name('pin');
            Route::get('/device', fn () => demo5NoStoreResponse(redirect()->route('user.device-lock')))->name('device');
            Route::get('/two-step', fn () => demo5NoStoreResponse(redirect()->route('user.two-step')))->name('two-step');
        });

        Route::post('/logout', function (Request $request) {
            /** @var User|null $user */
            $user = Auth::guard('web')->user();
            $token = trim((string) ($request->input('fcm_token') ?? $request->input('token') ?? ''));
            $deviceId = trim((string) $request->input('device_id', ''));

            if ($user !== null && (int) $user->id > 0 && ($token !== '' || $deviceId !== '')) {
                try {
                    $query = DB::table('fcm_tokens')->where('user_id', (int) $user->id);
                    demo5ApplyUserTokenScope($query);

                    if ($token !== '' && $deviceId !== '') {
                        $query->where(function ($sub) use ($token, $deviceId) {
                            $sub->where('fcm_token', $token)->orWhere('device_id', $deviceId);
                        });
                    } elseif ($token !== '') {
                        $query->where('fcm_token', $token);
                    } else {
                        $query->where('device_id', $deviceId);
                    }

                    $query->update([
                        'is_active'  => 0,
                        'updated_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Logout FCM token deactivation failed', [
                        'user_id' => $user->id,
                        'error'   => $e->getMessage(),
                    ]);
                }
            }

            $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id', 'mubk_synced_fcm_token']);

            try {
                $response = app(AuthController::class)->logout($request);
                if ($response) {
                    return demo5NoStoreResponse($response);
                }
            } catch (\Throwable $e) {
                Log::warning('AuthController::logout fallback triggered', [
                    'error' => $e->getMessage(),
                ]);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return demo5NoStoreResponse(
                redirect()
                    ->route('user.login')
                    ->with('status', 'আপনি সফলভাবে লগআউট হয়েছেন।')
            );
        })->name('logout');


        // =================================================================
        // Backward-Compatible Aliases (/user/modules/*)
        // =================================================================
        Route::prefix('modules')->name('modules.')->group(function () {
            Route::get('/add-user', fn () => redirect()->route('user.add-user'))->name('add-user');
            Route::get('/my-users', fn () => redirect()->route('user.my-users'))->name('my-users');
            Route::get('/flexiload', fn () => redirect()->route('user.flexiload.index'))->name('flexiload');
            Route::get('/drive-pack', fn () => redirect()->route('user.drive-pack'))->name('drive-pack');
            Route::get('/history', fn () => demo5NoStoreResponse(redirect()->route('user.history')))->name('history');
            Route::get('/regular-pack', fn () => redirect()->route('user.regular-pack'))->name('regular-pack');
            Route::get('/bkash', fn () => redirect()->route('user.bkash'))->name('bkash');
            Route::get('/nagad', fn () => redirect()->route('user.nagad'))->name('nagad');
            Route::get('/rocket', fn () => redirect()->route('user.rocket'))->name('rocket');
            Route::get('/pay-bill', fn () => redirect()->route('user.pay-bill'))->name('pay-bill');
            Route::get('/whatsapp', fn () => demo5NoStoreResponse(redirect()->route('user.whatsapp')))->name('whatsapp');
            Route::get('/telegram', fn () => demo5NoStoreResponse(redirect()->route('user.telegram')))->name('telegram');
            Route::get('/youtube', fn () => demo5NoStoreResponse(redirect()->route('user.youtube')))->name('youtube');
            Route::get('/shopping', fn () => demo5NoStoreResponse(redirect()->route('user.shopping')))->name('shopping');
            Route::get('/shop', fn () => demo5NoStoreResponse(redirect()->route('user.shopping')))->name('shop');
            Route::get('/facebook', fn () => demo5NoStoreResponse(redirect()->route('user.facebook')))->name('facebook');
            Route::get('/instagram', fn () => demo5NoStoreResponse(redirect()->route('user.instagram')))->name('instagram');
            Route::get('/linkedin', fn () => demo5NoStoreResponse(redirect()->route('user.linkedin')))->name('linkedin');
            Route::get('/tiktok', fn () => demo5NoStoreResponse(redirect()->route('user.tiktok')))->name('tiktok');
            Route::get('/twitter', fn () => demo5NoStoreResponse(redirect()->route('user.twitter')))->name('twitter');
            Route::get('/password', fn () => demo5NoStoreResponse(redirect()->route('user.password')))->name('password');
            Route::get('/pin', fn () => demo5NoStoreResponse(redirect()->route('user.pin')))->name('pin');
            Route::get('/device-lock', fn () => demo5NoStoreResponse(redirect()->route('user.device-lock')))->name('device-lock');
            Route::get('/two-step', fn () => demo5NoStoreResponse(redirect()->route('user.two-step')))->name('two-step');
            Route::get('/support', fn () => demo5NoStoreResponse(redirect()->route('user.support')))->name('support');
            Route::get('/profile', fn () => demo5NoStoreResponse(redirect()->route('user.profile')))->name('profile');
            Route::get('/referral', fn () => demo5NoStoreResponse(redirect()->route('user.referral')))->name('referral');
            Route::get('/notice', fn () => demo5NoStoreResponse(redirect()->route('user.notice')))->name('notice');
        });
    });
});