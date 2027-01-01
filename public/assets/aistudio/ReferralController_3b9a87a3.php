<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\ReferralBonusService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ReferralController extends Controller
{
    private ReferralBonusService $referralService;

    public function __construct(ReferralBonusService $referralService)
    {
        $this->referralService = $referralService;
    }

    /**
     * Referral dashboard showing code, share link, active count,
     * and monthly referral counts (numbers only).
     */
    public function index(Request $request): View
    {
        $authUser = Auth::user();
        $userId   = (int) $authUser->id;
        $rawUser  = DB::table('users')->where('id', $userId)->first() ?? $authUser;

        $referralCode = $this->referralService->ensureReferralCode($userId, $rawUser->username ?? null);
        $referralLink = url('/ref/' . urlencode($referralCode));

        $selectedYear = (int) $request->query('year', $this->referralService->nowBd()->year);
        if ($selectedYear < 2020 || $selectedYear > 2100) {
            $selectedYear = $this->referralService->nowBd()->year;
        }

        $summary       = $this->buildNumericStats($userId, $selectedYear);
        $bonusHistory  = $this->fetchBonusHistory($userId, 20);
        $availableYears = $this->availableYears($userId);

        $branding = $this->resolveBranding();

        return view('user.referral.index', [
            'user'            => $rawUser,
            'referralCode'    => $referralCode,
            'referralLink'    => $referralLink,
            'stats'           => $summary['stats'],
            'monthlyCounts'   => $summary['monthly_counts'],
            'selectedYear'    => $selectedYear,
            'availableYears'  => $availableYears,
            'bonusHistory'    => $bonusHistory,
            'siteName'        => $branding['siteName'],
            'logoUrl'         => $branding['logoUrl'],
            'timezone'        => ReferralBonusService::TZ,
        ]);
    }

    /**
     * JSON stats endpoint (active count + monthly counts only).
     */
    public function stats(Request $request): JsonResponse
    {
        $userId = (int) Auth::id();
        $year   = (int) $request->query('year', $this->referralService->nowBd()->year);
        if ($year < 2020 || $year > 2100) {
            $year = $this->referralService->nowBd()->year;
        }

        $summary = $this->buildNumericStats($userId, $year);

        return response()->json([
            'status'         => 'success',
            'timezone'       => ReferralBonusService::TZ,
            'year'           => $year,
            'stats'          => $summary['stats'],
            'monthly_counts' => $summary['monthly_counts'],
        ]);
    }

    /**
     * Allow a user without an existing referrer to apply a referral code once.
     * Immediately sends a push notification to the referrer.
     */
    public function applyCode(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'referral_code' => ['required', 'string', 'min:3', 'max:32'],
        ]);

        $userId = (int) Auth::id();
        $code   = trim((string) $validated['referral_code']);

        if (!Schema::hasColumn('users', 'referred_by')) {
            $msg = 'Referral binding column is missing in database.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 500)
                : back()->with('error', $msg);
        }

        $me = DB::table('users')->where('id', $userId)->first();
        if (!$me) {
            abort(404);
        }

        if (!empty($me->referred_by)) {
            $msg = 'A referral code has already been applied to your account.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $referrer = $this->referralService->findReferrerByCode($code);
        if (!$referrer) {
            $msg = 'Invalid referral code.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 404)
                : back()->with('error', $msg);
        }

        if ((int) $referrer->id === $userId) {
            $msg = 'You cannot use your own referral code.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        // Prevent simple A -> B -> A circular reference
        if (!empty($referrer->referred_by) && (int) $referrer->referred_by === $userId) {
            $msg = 'Circular referral is not allowed.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $updated = DB::table('users')
            ->where('id', $userId)
            ->whereNull('referred_by')
            ->update([
                'referred_by' => (int) $referrer->id,
                'updated_at'  => $this->referralService->nowBd()->toDateTimeString(),
            ]);

        if ($updated === 1) {
            // Notify the referrer immediately via direct FCM HTTP v1 push
            $this->referralService->notifyReferrerOnSignup(
                (int) $referrer->id,
                $userId,
                $me->name ?? $me->username ?? null
            );
        }

        $msg = 'Referral code applied successfully.';
        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => $msg])
            : back()->with('success', $msg);
    }

    /**
     * Public redirect handler for /ref/{code} -> stores code in session/cookie and redirects to register.
     */
    public function capture(Request $request, string $code): RedirectResponse
    {
        $clean = strtoupper(trim($code));
        if ($clean !== '') {
            session()->put('pending_referral_code', $clean);
            cookie()->queue(cookie('mubk_ref_code', $clean, 60 * 24 * 30));
        }

        return redirect('/user/register?ref=' . urlencode($clean));
    }

    /**
     * Build strictly numeric counts (no referred user PII exposed).
     */
    private function buildNumericStats(int $userId, int $year): array
    {
        $nowBd      = $this->referralService->nowBd();
        $monthStart = $nowBd->copy()->startOfMonth()->toDateTimeString();

        $totalReferrals    = 0;
        $activeReferrals   = 0;
        $inactiveReferrals = 0;
        $thisMonthCount    = 0;
        $monthlyMap        = [];

        if (Schema::hasColumn('users', 'referred_by')) {
            $base = DB::table('users')->where('referred_by', $userId);

            $totalReferrals  = (int) (clone $base)->count();
            $activeReferrals = $this->referralService->countActiveReferrals($userId);
            $inactiveReferrals = max(0, $totalReferrals - $activeReferrals);

            if (Schema::hasColumn('users', 'created_at')) {
                $thisMonthCount = (int) (clone $base)
                    ->where('created_at', '>=', $monthStart)
                    ->count();

                // Aggregate monthly referral counts for selected year (numbers only)
                $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, ReferralBonusService::TZ)->toDateTimeString();
                $yearEnd   = Carbon::create($year, 12, 31, 23, 59, 59, ReferralBonusService::TZ)->toDateTimeString();

                $rows = (clone $base)
                    ->whereBetween('created_at', [$yearStart, $yearEnd])
                    ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, COUNT(*) as total")
                    ->groupBy('ym')
                    ->pluck('total', 'ym');

                foreach ($rows as $ym => $cnt) {
                    $monthlyMap[(string) $ym] = (int) $cnt;
                }
            }
        }

        $totalBonus     = 0.0;
        $thisMonthBonus = 0.0;
        if (Schema::hasTable('referral_bonuses')) {
            $bQuery = DB::table('referral_bonuses')
                ->where('referrer_id', $userId)
                ->where('status', 'credited');

            $totalBonus = round((float) (clone $bQuery)->sum('bonus_amount'), 2);
            $thisMonthBonus = round((float) (clone $bQuery)->where('created_at', '>=', $monthStart)->sum('bonus_amount'), 2);
        }

        $monthNamesBn = [
            1 => 'জানুয়ারি', 2 => 'ফেব্রুয়ারি', 3 => 'মার্চ', 4 => 'এপ্রিল',
            5 => 'মে', 6 => 'জুন', 7 => 'জুলাই', 8 => 'আগস্ট',
            9 => 'সেপ্টেম্বর', 10 => 'অক্টোবর', 11 => 'নভেম্বর', 12 => 'ডিসেম্বর',
        ];

        $monthlyCounts = [];
        for ($m = 1; $m <= 12; $m++) {
            $key = sprintf('%04d-%02d', $year, $m);
            $monthlyCounts[] = [
                'month'    => $key,
                'label'    => Carbon::create($year, $m, 1)->format('M Y'),
                'label_bn' => $monthNamesBn[$m] . ' ' . $year,
                'count'    => (int) ($monthlyMap[$key] ?? 0), // count only
            ];
        }

        return [
            'stats' => [
                'total_referrals'      => $totalReferrals,
                'active_referrals'     => $activeReferrals,
                'inactive_referrals'   => $inactiveReferrals,
                'this_month_referrals' => $thisMonthCount,
                'total_bonus_earned'   => $totalBonus,
                'this_month_bonus'     => $thisMonthBonus,
            ],
            'monthly_counts' => $monthlyCounts,
        ];
    }

    private function availableYears(int $userId): array
    {
        $currentYear = (int) $this->referralService->nowBd()->year;
        $years = [$currentYear];

        if (Schema::hasColumn('users', 'referred_by') && Schema::hasColumn('users', 'created_at')) {
            $minDate = DB::table('users')->where('referred_by', $userId)->min('created_at');
            if ($minDate) {
                $minYear = (int) Carbon::parse($minDate)->year;
                for ($y = $minYear; $y <= $currentYear; $y++) {
                    $years[] = $y;
                }
            }
        }

        $years = array_values(array_unique($years));
        rsort($years);
        return $years;
    }

    private function fetchBonusHistory(int $userId, int $limit = 20)
    {
        if (!Schema::hasTable('referral_bonuses')) {
            return collect();
        }

        return DB::table('referral_bonuses')
            ->where('referrer_id', $userId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function ($row) {
                $row->created_at_bd = Carbon::parse($row->created_at)
                    ->setTimezone(ReferralBonusService::TZ)
                    ->format('d M Y, h:i A') . ' (BST)';
                return $row;
            });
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
}