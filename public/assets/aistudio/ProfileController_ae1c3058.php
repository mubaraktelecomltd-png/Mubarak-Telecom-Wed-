<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\ReferralBonusService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    private const TZ                 = 'Asia/Dhaka';
    private const AVATAR_RELATIVE_DIR = 'uploads/avatars';
    private const MAX_SECRET_ATTEMPTS = 5;
    private const LOCK_SECONDS        = 900; // 15 minutes

    private function nowBd(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    private function formatBd($timestamp, string $format = 'd M Y, h:i A'): string
    {
        if (!$timestamp) {
            return '—';
        }
        try {
            return Carbon::parse($timestamp)->setTimezone(self::TZ)->format($format) . ' (BST)';
        } catch (Throwable) {
            return (string) $timestamp;
        }
    }

    /**
     * Profile overview: avatar, personal info, referral code + counts, trusted devices & recent logins.
     */
    public function index(Request $request): View
    {
        $authUser = Auth::user();
        $userId   = (int) $authUser->id;
        $rawUser  = DB::table('users')->where('id', $userId)->first() ?? $authUser;
        $branding = $this->resolveBranding();

        $avatarUrl = $this->resolveAvatarUrl($rawUser);

        $levelName = 'Member';
        if (Schema::hasTable('reseller_levels') && !empty($rawUser->reseller_level_id)) {
            $lvl = DB::table('reseller_levels')->where('id', $rawUser->reseller_level_id)->first();
            if ($lvl) {
                $levelName = (string) ($lvl->name ?? $lvl->title ?? 'Member');
            }
        }

        // Referral code & active count summary
        $referralCode = '';
        $activeReferrals = 0;
        if (class_exists(ReferralBonusService::class)) {
            $refService      = app(ReferralBonusService::class);
            $referralCode    = $refService->ensureReferralCode($userId, $rawUser->username ?? null);
            $activeReferrals = $refService->countActiveReferrals($userId);
        } else {
            $referralCode = (string) ($rawUser->referral_code ?? $rawUser->ref_code ?? '');
        }
        $referralLink = $referralCode !== '' ? url('/ref/' . urlencode($referralCode)) : '';

        // Trusted devices list (own only)
        $trustedDevices = Schema::hasTable('user_trusted_devices')
            ? DB::table('user_trusted_devices')
                ->where('user_id', $userId)
                ->orderByDesc('last_used_at')
                ->get()
                ->map(function ($d) {
                    $d->last_used_bd = $this->formatBd($d->last_used_at ?? $d->updated_at ?? null);
                    $d->has_biometric = !empty($d->credential_id);
                    unset($d->credential_id, $d->device_hash);
                    return $d;
                })
            : collect();

        // Recent login logs (own only)
        $loginLogs = Schema::hasTable('user_login_logs')
            ? DB::table('user_login_logs')
                ->where('user_id', $userId)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(function ($log) {
                    $log->created_at_bd = $this->formatBd($log->created_at);
                    return $log;
                })
            : collect();

        return view('user.profile.index', [
            'user'            => $rawUser,
            'avatarUrl'       => $avatarUrl,
            'levelName'       => $levelName,
            'balance'         => round((float) ($rawUser->balance ?? 0), 2),
            'driveBalance'    => round((float) ($rawUser->drive_balance ?? 0), 2),
            'bankBalance'     => round((float) ($rawUser->bank_balance ?? 0), 2),
            'referralCode'    => $referralCode,
            'referralLink'    => $referralLink,
            'activeReferrals' => $activeReferrals,
            'trustedDevices'  => $trustedDevices,
            'loginLogs'       => $loginLogs,
            'siteName'        => $branding['siteName'],
            'logoUrl'         => $branding['logoUrl'],
            'timezone'        => self::TZ,
        ]);
    }

    /**
     * Update allowed basic profile fields (never modifies balance, role, level, or status).
     */
    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $userId = (int) Auth::id();

        $validated = $request->validate([
            'name'      => ['required', 'string', 'min:2', 'max:120'],
            'email'     => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($userId)],
            'phone'     => ['required', 'string', 'min:10', 'max:25', Rule::unique('users', 'phone')->ignore($userId)],
            'shop_name' => ['nullable', 'string', 'max:120'],
            'address'   => ['nullable', 'string', 'max:255'],
        ]);

        $update = [
            'name'       => trim((string) $validated['name']),
            'email'      => strtolower(trim((string) $validated['email'])),
            'phone'      => trim((string) $validated['phone']),
            'updated_at' => $this->nowBd()->toDateTimeString(),
        ];

        foreach (['shop_name', 'address'] as $optCol) {
            if (array_key_exists($optCol, $validated) && Schema::hasColumn('users', $optCol)) {
                $val = trim((string) ($validated[$optCol] ?? ''));
                $update[$optCol] = $val !== '' ? $val : null;
            }
        }

        DB::table('users')->where('id', $userId)->update($update);

        $msg = 'Profile updated successfully.';
        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => $msg])
            : back()->with('success', $msg);
    }

    /**
     * Upload / replace user profile photo securely (JPG, PNG, WebP only, max 2MB).
     */
    public function updatePhoto(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['photo'];

        // Verify actual image header bytes (blocks renamed scripts or SVG payloads)
        $imgInfo = @getimagesize($file->getRealPath());
        $allowedTypes = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_WEBP => 'webp',
        ];
        if (!is_array($imgInfo) || !isset($allowedTypes[$imgInfo[2]])) {
            $msg = 'Only valid JPG, PNG, or WebP images are allowed.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $targetColumns = $this->existingAvatarColumns();
        if (empty($targetColumns)) {
            $msg = 'No avatar column found in users table. Please run the provided SQL.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 500)
                : back()->with('error', $msg);
        }

        $userId  = (int) Auth::id();
        $rawUser = DB::table('users')->where('id', $userId)->first();

        $avatarDir = public_path(self::AVATAR_RELATIVE_DIR);
        if (!is_dir($avatarDir)) {
            @mkdir($avatarDir, 0755, true);
        }

        // Deny script execution inside uploads/avatars on Apache/cPanel
        $htaccessPath = $avatarDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccessPath)) {
            @file_put_contents(
                $htaccessPath,
                "<FilesMatch \"\\.(php|phtml|php3|php4|php5|php7|php8|phar|sh|pl|py|cgi)$\">\n    Require all denied\n</FilesMatch>\nOptions -Indexes -ExecCGI\n"
            );
        }

        $ext      = $allowedTypes[$imgInfo[2]];
        $filename = 'u' . $userId . '_' . Str::uuid()->toString() . '.' . $ext;
        $relPath  = self::AVATAR_RELATIVE_DIR . '/' . $filename;

        try {
            $file->move($avatarDir, $filename);
        } catch (Throwable $e) {
            Log::error('Avatar upload failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            $msg = 'Failed to save profile photo. Please try again.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 500)
                : back()->with('error', $msg);
        }

        // Delete old local avatar files safely (strict path confinement check)
        if ($rawUser) {
            foreach ($targetColumns as $col) {
                $old = trim((string) ($rawUser->{$col} ?? ''));
                if ($old !== '') {
                    $this->safeDeleteOldAvatar($old);
                }
            }
        }

        $update = ['updated_at' => $this->nowBd()->toDateTimeString()];
        foreach ($targetColumns as $col) {
            $update[$col] = $relPath;
        }

        DB::table('users')->where('id', $userId)->update($update);

        $photoUrl = asset($relPath) . '?v=' . time();
        $msg      = 'Profile photo updated successfully.';

        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => $msg, 'avatar_url' => $photoUrl])
            : back()->with('success', $msg);
    }

    /**
     * Remove user profile photo safely.
     */
    public function deletePhoto(Request $request): RedirectResponse|JsonResponse
    {
        $targetColumns = $this->existingAvatarColumns();
        if (empty($targetColumns)) {
            $msg = 'No avatar column found in users table.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 500)
                : back()->with('error', $msg);
        }

        $userId  = (int) Auth::id();
        $rawUser = DB::table('users')->where('id', $userId)->first();

        if ($rawUser) {
            foreach ($targetColumns as $col) {
                $old = trim((string) ($rawUser->{$col} ?? ''));
                if ($old !== '') {
                    $this->safeDeleteOldAvatar($old);
                }
            }
        }

        $update = ['updated_at' => $this->nowBd()->toDateTimeString()];
        foreach ($targetColumns as $col) {
            $update[$col] = null;
        }
        DB::table('users')->where('id', $userId)->update($update);

        $msg = 'Profile photo removed successfully.';
        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => $msg])
            : back()->with('success', $msg);
    }

    /**
     * Change account password with rate-limit, current password check, and security push alert.
     */
    public function updatePassword(Request $request): RedirectResponse|JsonResponse
    {
        $userId = (int) Auth::id();
        $key    = 'profile_pwd:' . $userId;

        if (RateLimiter::tooManyAttempts($key, self::MAX_SECRET_ATTEMPTS)) {
            $mins = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            $msg  = "Too many invalid attempts. Please try again in {$mins} minutes.";
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 429)
                : back()->with('error', $msg);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:128'],
            'password'         => ['required', 'string', 'min:6', 'max:128', 'confirmed'],
        ]);

        $weak = ['123456', '1234567', '12345678', 'password', 'qwerty', '000000', '111111'];
        if (in_array(strtolower($validated['password']), $weak, true)) {
            $msg = 'Please choose a stronger password.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $rawUser = DB::table('users')->where('id', $userId)->first();
        if (!$rawUser || !Hash::check($validated['current_password'], (string) ($rawUser->password ?? ''))) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            $msg = 'Current password is incorrect.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if (hash_equals($validated['current_password'], $validated['password'])) {
            $msg = 'New password must be different from your current password.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        RateLimiter::clear($key);

        $nowBd = $this->nowBd();
        DB::table('users')->where('id', $userId)->update([
            'password'   => Hash::make($validated['password']),
            'updated_at' => $nowBd->toDateTimeString(),
        ]);

        $request->session()->regenerate();

        $this->dispatchSecurityPush(
            $userId,
            'Password Changed',
            sprintf('Your account password was changed on %s BST (IP: %s). If this was not you, contact support immediately.', $nowBd->format('d M Y, h:i A'), $request->ip() ?? 'Unknown'),
            ['type' => 'security_password_changed', 'timezone' => self::TZ],
            route('user.profile')
        );

        $msg = 'Password updated successfully.';
        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => $msg])
            : back()->with('success', $msg);
    }

    /**
     * Change transaction/login Security PIN atomically with rate-limit, auto-hash, and push alert.
     */
    public function updatePin(Request $request): RedirectResponse|JsonResponse
    {
        $userId = (int) Auth::id();
        $key    = 'profile_pin:' . $userId;

        if (RateLimiter::tooManyAttempts($key, self::MAX_SECRET_ATTEMPTS)) {
            $mins = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            $msg  = "Too many invalid PIN attempts. Please try again in {$mins} minutes.";
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 429)
                : back()->with('error', $msg);
        }

        $validated = $request->validate([
            'current_pin' => ['required', 'digits_between:4,6'],
            'pin'         => ['required', 'digits_between:4,6', 'confirmed'],
        ]);

        $newPin = (string) $validated['pin'];
        if (preg_match('/^(\d)\1+$/', $newPin) || in_array($newPin, ['1234', '12345', '123456', '4321', '654321'], true)) {
            $msg = 'Please choose a stronger PIN (avoid repeating or sequential digits).';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if (hash_equals((string) $validated['current_pin'], $newPin)) {
            $msg = 'New PIN must be different from your current PIN.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $nowBd = $this->nowBd();
        $ok    = false;

        DB::transaction(function () use ($userId, $validated, $newPin, $nowBd, &$ok) {
            $row = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            if (!$row) {
                return;
            }

            $storedPin = (string) ($row->pin ?? '');
            $matched   = !empty(password_get_info($storedPin)['algo'])
                ? Hash::check((string) $validated['current_pin'], $storedPin)
                : hash_equals($storedPin, (string) $validated['current_pin']);

            if (!$matched) {
                return;
            }

            DB::table('users')->where('id', $userId)->update([
                'pin'              => Hash::make($newPin),
                'pin_attempts'     => 0,
                'pin_locked_until' => null,
                'updated_at'       => $nowBd->toDateTimeString(),
            ]);

            $ok = true;
        });

        if (!$ok) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            $msg = 'Current PIN is incorrect.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        $this->dispatchSecurityPush(
            $userId,
            'Security PIN Changed',
            sprintf('Your Security PIN was changed on %s BST (IP: %s). If this was not you, contact support immediately.', $nowBd->format('d M Y, h:i A'), $request->ip() ?? 'Unknown'),
            ['type' => 'security_pin_changed', 'timezone' => self::TZ],
            route('user.profile')
        );

        $msg = 'Security PIN updated successfully.';
        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => $msg])
            : back()->with('success', $msg);
    }

    /**
     * Remove a trusted device (strict ownership check).
     */
    public function removeDevice(Request $request, int $id): RedirectResponse|JsonResponse
    {
        if (!Schema::hasTable('user_trusted_devices')) {
            $msg = 'Trusted devices table is unavailable.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 404)
                : back()->with('error', $msg);
        }

        $deleted = DB::table('user_trusted_devices')
            ->where('id', $id)
            ->where('user_id', Auth::id())
            ->delete();

        if (!$deleted) {
            $msg = 'Trusted device not found.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 404)
                : back()->with('error', $msg);
        }

        $msg = 'Trusted device removed successfully.';
        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => $msg])
            : back()->with('success', $msg);
    }

    /**
     * Detect which avatar columns exist on `users`.
     */
    private function existingAvatarColumns(): array
    {
        $candidates = ['avatar', 'profile_photo_path', 'profile_photo', 'photo', 'profile_image', 'image', 'picture'];
        $existing   = [];

        foreach ($candidates as $col) {
            if (Schema::hasColumn('users', $col)) {
                $existing[] = $col;
            }
        }

        return $existing;
    }

    private function resolveAvatarUrl(object $rawUser): ?string
    {
        foreach (['avatar', 'profile_photo_path', 'profile_photo', 'photo', 'profile_image', 'image', 'picture'] as $col) {
            if (!isset($rawUser->{$col}) || trim((string) $rawUser->{$col}) === '') {
                continue;
            }
            $raw = trim((string) $rawUser->{$col});
            if (preg_match('#^https?://#i', $raw)) {
                return $raw;
            }
            $clean = ltrim(preg_replace('#^(public/|storage/)#', '', $raw), '/');
            if (is_file(public_path($clean))) {
                return asset($clean);
            }
            if (is_file(public_path('storage/' . $clean))) {
                return asset('storage/' . $clean);
            }
        }

        return null;
    }

    /**
     * Delete old avatar file strictly if it resides inside public/uploads/avatars.
     */
    private function safeDeleteOldAvatar(string $rawPath): void
    {
        if (preg_match('#^https?://#i', $rawPath)) {
            return;
        }

        $baseDir = realpath(public_path(self::AVATAR_RELATIVE_DIR));
        if (!$baseDir) {
            return;
        }

        $clean    = ltrim(preg_replace('#^public/#', '', $rawPath), '/');
        $fullPath = realpath(public_path($clean));

        if ($fullPath && str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function resolveBranding(): array
    {
        $siteName = config('app.name', 'Mubarak Telecom');
        $logoUrl  = null;

        if (Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'setting_key')) {
            $pairs = DB::table('site_settings')
                ->whereIn('setting_key', ['site_name', 'app_name', 'site_logo', 'logo'])
                ->pluck('setting_value', 'setting_key');

            $siteName = trim((string) ($pairs['site_name'] ?? $pairs['app_name'] ?? $siteName));
            $rawLogo  = trim((string) ($pairs['site_logo'] ?? $pairs['logo'] ?? ''));
            if ($rawLogo !== '') {
                $logoUrl = preg_match('#^https?://#i', $rawLogo)
                    ? $rawLogo
                    : asset(ltrim(preg_replace('#^(public/|storage/)#', '', $rawLogo), '/'));
            }
        }

        return ['siteName' => $siteName, 'logoUrl' => $logoUrl];
    }

    /**
     * Direct FCM HTTP v1 security push notification (zero DB notification writes).
     */
    private function dispatchSecurityPush(int $userId, string $title, string $body, array $meta, string $targetUrl): void
    {
        try {
            if (!Schema::hasTable('fcm_tokens')) {
                return;
            }

            $tokenCol = Schema::hasColumn('fcm_tokens', 'fcm_token')
                ? 'fcm_token'
                : (Schema::hasColumn('fcm_tokens', 'token') ? 'token' : null);

            if (!$tokenCol) {
                return;
            }

            $q = DB::table('fcm_tokens')->where('user_id', $userId);
            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $q->where('is_active', 1);
            }
            $tokens = $q->pluck($tokenCol)->filter()->unique()->values()->all();
            if (empty($tokens)) {
                return;
            }

            $creds = $this->loadFirebaseCredentials();
            if (!$creds) {
                return;
            }

            $auth = $this->getFirebaseAccessToken($creds);
            if (!$auth) {
                return;
            }

            $projectId = trim((string) (config('services.firebase.project_id') ?? env('FIREBASE_PROJECT_ID', ''))) ?: (string) $creds['project_id'];
            $endpoint  = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            $data = [
                'title'   => $title,
                'body'    => $body,
                'message' => $body,
                'url'     => $targetUrl,
                'link'    => $targetUrl,
            ];
            foreach ($meta as $k => $v) {
                if ($v !== null) {
                    $data[(string) $k] = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
                }
            }

            foreach ($tokens as $token) {
                $res = Http::timeout(8)
                    ->withToken($auth['token'])
                    ->acceptJson()
                    ->post($endpoint, [
                        'message' => [
                            'token'        => $token,
                            'notification' => ['title' => $title, 'body' => $body],
                            'data'         => $data,
                            'android'      => [
                                'priority'     => 'HIGH',
                                'notification' => [
                                    'channel_id' => 'mubk_alerts',
                                    'sound'      => 'default',
                                    'title'      => $title,
                                    'body'       => $body,
                                ],
                            ],
                        ],
                    ]);

                if ($res->successful()) {
                    continue;
                }

                $status = $res->status();
                if ($status === 401) {
                    Cache::forget($auth['cache_key']);
                }
                if ($status === 404 || str_contains($res->body(), 'UNREGISTERED') || str_contains($res->body(), 'NOT_FOUND')) {
                    if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                        DB::table('fcm_tokens')->where($tokenCol, $token)->update(['is_active' => 0]);
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Profile security FCM v1 push skipped: ' . $e->getMessage());
        }
    }

    private function loadFirebaseCredentials(): ?array
    {
        $candidates = [];
        $envPath = trim((string) (config('services.firebase.credentials') ?? env('FIREBASE_CREDENTIALS', '')), " \t\n\r\0\x0B\"'");
        if ($envPath !== '') {
            $candidates[] = str_starts_with($envPath, '/') ? $envPath : base_path($envPath);
        }

        $firebaseDir = storage_path('app/firebase');
        if (@is_dir($firebaseDir)) {
            foreach ((array) (@glob($firebaseDir . '/*.json') ?: []) as $file) {
                $candidates[] = $file;
            }
        }

        foreach (array_unique($candidates) as $path) {
            if (!@is_file($path) || !@is_readable($path)) {
                continue;
            }
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded) && !empty($decoded['client_email']) && !empty($decoded['private_key']) && !empty($decoded['project_id'])) {
                return $decoded;
            }
        }

        return null;
    }

    private function getFirebaseAccessToken(array $credentials): ?array
    {
        $clientEmail = (string) $credentials['client_email'];
        $privateKey  = (string) $credentials['private_key'];
        $tokenUri    = (string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $cacheKey    = 'fcm_v1_oauth_token_' . sha1($clientEmail . '|' . (string) $credentials['project_id']);

        if ($cached = Cache::get($cacheKey)) {
            return ['token' => $cached, 'cache_key' => $cacheKey];
        }

        $now = time();
        $b64 = static fn (string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $unsigned = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' .
            $b64((string) json_encode([
                'iss'   => $clientEmail,
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => $tokenUri,
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));

        $signature = '';
        if (!openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $res = Http::asForm()->timeout(8)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $unsigned . '.' . $b64($signature),
        ]);

        if (!$res->successful()) {
            return null;
        }

        $token = (string) ($res->json('access_token') ?? '');
        if ($token === '') {
            return null;
        }

        Cache::put($cacheKey, $token, now()->addMinutes(50));
        return ['token' => $token, 'cache_key' => $cacheKey];
    }
}