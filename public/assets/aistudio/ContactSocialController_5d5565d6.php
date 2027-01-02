<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SiteBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ContactSocialController extends Controller
{
    private const VIEW = 'admin.settings.website';
    private const TABLE = 'site_settings';
    private const CACHE_KEY = 'contact_social_settings';
    private const CACHE_TTL = 300;

    private function defaults(): array
    {
        return [
            'contact_phone'          => '',
            'contact_whatsapp'       => '',
            'contact_telegram'       => '',
            'contact_email'          => '',
            'contact_address'        => '',
            'contact_support_hours'  => '24/7 Live Support',
            'social_facebook'        => '',
            'social_youtube'         => '',
            'social_instagram'       => '',
            'social_tiktok'          => '',
            'social_linkedin'        => '',
            'social_twitter'         => '',
            'social_telegram_channel'=> '',
            'contact_page_enabled'   => '1',
            'social_bar_enabled'     => '1',
        ];
    }

    public function index()
    {
        $viewName = view()->exists(self::VIEW)
            ? self::VIEW
            : 'admin.global.website';

        return view($viewName, [
            'contactSettings' => $this->loadContactSettings(),
            'branding'        => class_exists(SiteBranding::class) ? SiteBranding::get() : [],
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'contact_phone'           => ['nullable', 'string', 'max:60'],
            'contact_whatsapp'        => ['nullable', 'string', 'max:180'],
            'contact_telegram'        => ['nullable', 'string', 'max:180'],
            'contact_email'           => ['nullable', 'email', 'max:120'],
            'contact_address'         => ['nullable', 'string', 'max:300'],
            'contact_support_hours'   => ['nullable', 'string', 'max:120'],
            'social_facebook'         => ['nullable', 'string', 'max:255'],
            'social_youtube'          => ['nullable', 'string', 'max:255'],
            'social_instagram'        => ['nullable', 'string', 'max:255'],
            'social_tiktok'           => ['nullable', 'string', 'max:255'],
            'social_linkedin'         => ['nullable', 'string', 'max:255'],
            'social_twitter'          => ['nullable', 'string', 'max:255'],
            'social_telegram_channel' => ['nullable', 'string', 'max:255'],
            'contact_page_enabled'    => ['nullable', 'boolean'],
            'social_bar_enabled'      => ['nullable', 'boolean'],
        ], [
            'contact_email.email' => 'সঠিক ইমেইল ঠিকানা লিখুন।',
        ]);

        if (!Schema::hasTable(self::TABLE)) {
            return $this->redirectBackWithError('সেটিংস টেবিল পাওয়া যায়নি। অনুগ্রহ করে ডাটাবেজ যাচাই করুন।');
        }

        $defaults = $this->defaults();

        $pairs = [
            'contact_phone'           => trim((string) ($validated['contact_phone'] ?? '')),
            'contact_whatsapp'        => $this->normalizeContactLink((string) ($validated['contact_whatsapp'] ?? ''), 'whatsapp'),
            'contact_telegram'        => $this->normalizeContactLink((string) ($validated['contact_telegram'] ?? ''), 'telegram'),
            'contact_email'           => trim((string) ($validated['contact_email'] ?? '')),
            'contact_address'         => trim((string) ($validated['contact_address'] ?? '')),
            'contact_support_hours'   => trim((string) ($validated['contact_support_hours'] ?? '')) ?: $defaults['contact_support_hours'],
            'social_facebook'         => $this->normalizeUrl((string) ($validated['social_facebook'] ?? '')),
            'social_youtube'          => $this->normalizeUrl((string) ($validated['social_youtube'] ?? '')),
            'social_instagram'        => $this->normalizeUrl((string) ($validated['social_instagram'] ?? '')),
            'social_tiktok'           => $this->normalizeUrl((string) ($validated['social_tiktok'] ?? '')),
            'social_linkedin'         => $this->normalizeUrl((string) ($validated['social_linkedin'] ?? '')),
            'social_twitter'          => $this->normalizeUrl((string) ($validated['social_twitter'] ?? '')),
            'social_telegram_channel' => $this->normalizeContactLink((string) ($validated['social_telegram_channel'] ?? ''), 'telegram'),
            'contact_page_enabled'    => $request->boolean('contact_page_enabled') ? '1' : '0',
            'social_bar_enabled'      => $request->boolean('social_bar_enabled') ? '1' : '0',
        ];

        try {
            DB::transaction(function () use ($pairs) {
                $this->persistPairs($pairs);
            });
        } catch (Throwable $e) {
            Log::error('Failed to update Contact & Social Links settings', [
                'error' => $e->getMessage(),
                'file'  => $e->getFile() . ':' . $e->getLine(),
            ]);

            return $this->redirectBackWithError('Contact & Social Links সংরক্ষণ করতে সমস্যা হয়েছে।');
        }

        Cache::forget(self::CACHE_KEY);
        Cache::forget('site_settings');

        $target = Route::has('admin.settings.website')
            ? redirect()->route('admin.settings.website')
            : back();

        return $target->with('success', 'Contact & Social Links সফলভাবে সংরক্ষণ করা হয়েছে!');
    }

    private function loadContactSettings(): array
    {
        $defaults = $this->defaults();

        if (!Schema::hasTable(self::TABLE)) {
            return $defaults;
        }

        $stored = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return DB::table(self::TABLE)
                ->whereIn('setting_key', array_keys($this->defaults()))
                ->pluck('setting_value', 'setting_key')
                ->toArray();
        });

        return array_merge($defaults, $stored);
    }

    private function normalizeUrl(string $raw): string
    {
        $val = trim($raw);
        if ($val === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $val)) {
            $val = 'https://' . ltrim($val, '/');
        }
        return filter_var($val, FILTER_VALIDATE_URL) ? $val : trim($raw);
    }

    private function normalizeContactLink(string $raw, string $platform): string
    {
        $val = trim($raw);
        if ($val === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $val)) {
            return $val;
        }
        $clean = ltrim($val, '@/');
        if ($platform === 'whatsapp') {
            $digits = preg_replace('/\D+/', '', $clean);
            return $digits !== '' ? 'https://wa.me/' . $digits : $val;
        }
        if ($platform === 'telegram') {
            return $clean !== '' ? 'https://t.me/' . $clean : $val;
        }
        return $val;
    }

    private function persistPairs(array $pairs): void
    {
        $hasUpdatedAt = Schema::hasColumn(self::TABLE, 'updated_at');
        $hasCreatedAt = Schema::hasColumn(self::TABLE, 'created_at');
        $existingKeys = DB::table(self::TABLE)
            ->whereIn('setting_key', array_keys($pairs))
            ->pluck('setting_key')
            ->flip()
            ->all();
        $now = now();

        foreach ($pairs as $key => $value) {
            $payload = ['setting_value' => $value];

            if ($hasUpdatedAt) {
                $payload['updated_at'] = $now;
            }

            if (!isset($existingKeys[$key]) && $hasCreatedAt) {
                $payload['created_at'] = $now;
            }

            DB::table(self::TABLE)->updateOrInsert(['setting_key' => $key], $payload);
        }
    }

    private function redirectBackWithError(string $message)
    {
        $target = Route::has('admin.settings.website')
            ? redirect()->route('admin.settings.website')
            : back();

        return $target
            ->withInput()
            ->with('error', $message);
    }
}
