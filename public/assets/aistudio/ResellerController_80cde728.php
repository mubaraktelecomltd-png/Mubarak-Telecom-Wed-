<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ResellerController extends Controller
{
    private const HIERARCHY_LEVELS = [
        'sub_admin' => 'Sub Admin',
        'house'     => 'House',
        'dgm'       => 'DGM',
        'dealer'    => 'Dealer',
        'seller'    => 'Seller',
        'retail'    => 'Retail',
    ];

    private function extractCleanString(mixed $value): string
    {
        if (is_null($value)) {
            return '';
        }

        if (is_array($value)) {
            foreach (['display_name', 'name', 'title', 'label', 'site_name'] as $key) {
                if (!empty($value[$key]) && is_scalar($value[$key])) {
                    return trim((string) $value[$key]);
                }
            }
            return '';
        }

        if (is_object($value)) {
            foreach (['display_name', 'name', 'title', 'label', 'site_name'] as $key) {
                if (isset($value->{$key}) && is_scalar($value->{$key}) && trim((string) $value->{$key}) !== '') {
                    return trim((string) $value->{$key});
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

    private function resolveBranding(): array
    {
        $siteName = null;
        $siteLogo = null;

        foreach (['general_settings', 'site_settings', 'settings', 'app_settings'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            if ($table === 'site_settings'
                && Schema::hasColumn($table, 'setting_key')
                && Schema::hasColumn($table, 'setting_value')) {
                if (!$siteName) {
                    $val = DB::table($table)->where('setting_key', 'site_name')->value('setting_value');
                    $clean = $this->extractCleanString($val);
                    if ($clean !== '') {
                        $siteName = $clean;
                    }
                }
                if (!$siteLogo) {
                    $logoVal = DB::table($table)
                        ->whereIn('setting_key', ['site_logo', 'logo', 'app_logo', 'brand_logo'])
                        ->value('setting_value');
                    $cleanLogo = $this->extractCleanString($logoVal);
                    if ($cleanLogo !== '') {
                        $siteLogo = $cleanLogo;
                    }
                }
            } else {
                $row = DB::table($table)->orderBy('id', 'asc')->first();
                if ($row) {
                    if (!$siteName) {
                        foreach (['site_name', 'app_name', 'brand_name', 'company_name', 'title', 'name'] as $col) {
                            if (isset($row->{$col})) {
                                $clean = $this->extractCleanString($row->{$col});
                                if ($clean !== '') {
                                    $siteName = $clean;
                                    break;
                                }
                            }
                        }
                    }
                    if (!$siteLogo) {
                        foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo'] as $lcol) {
                            if (isset($row->{$lcol})) {
                                $cleanLogo = $this->extractCleanString($row->{$lcol});
                                if ($cleanLogo !== '') {
                                    $siteLogo = $cleanLogo;
                                    break;
                                }
                            }
                        }
                    }
                }
            }

            if ($siteName && $siteLogo) {
                break;
            }
        }

        return [
            'siteName' => $siteName ?: (config('app.name') ?: 'Telecom Server Pro'),
            'siteLogo' => $siteLogo,
        ];
    }

    private function normalizeRole(string $raw): string
    {
        $clean = strtolower(str_replace(['-', ' '], '_', trim($raw)));

        if (in_array($clean, ['super_admin', 'superadmin', 'admin'], true)) {
            return $clean === 'admin' ? 'admin' : 'super_admin';
        }
        if (in_array($clean, ['subadmin', 'sub_admin'], true)) {
            return 'sub_admin';
        }
        if (array_key_exists($clean, self::HIERARCHY_LEVELS)) {
            return $clean;
        }
        if (in_array($clean, ['user', 'reseller', 'retailer'], true)) {
            return 'retail';
        }

        return $clean !== '' ? $clean : 'retail';
    }

    private function resolveRoleFromLevelId(?int $levelId): ?string
    {
        if (!$levelId || !Schema::hasTable('reseller_levels')) {
            return null;
        }

        $lvl = DB::table('reseller_levels')->where('id', $levelId)->first();
        if (!$lvl) {
            return null;
        }

        $slugOrName = $lvl->slug ?? $lvl->code ?? $lvl->name ?? '';
        return $this->normalizeRole((string) $slugOrName);
    }

    private function resolveUserRole(object $userRow): string
    {
        if (!empty($userRow->reseller_level_id)) {
            $fromLvl = $this->resolveRoleFromLevelId((int) $userRow->reseller_level_id);
            if ($fromLvl) {
                return $fromLvl;
            }
        }

        foreach (['role', 'user_type', 'level', 'type', 'account_type'] as $col) {
            if (isset($userRow->{$col}) && trim((string) $userRow->{$col}) !== '') {
                return $this->normalizeRole((string) $userRow->{$col});
            }
        }

        if (Schema::hasTable('model_has_roles') && Schema::hasTable('roles')) {
            $roleName = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_id', $userRow->id)
                ->value('roles.name');
            if ($roleName) {
                return $this->normalizeRole((string) $roleName);
            }
        }

        return 'retail';
    }

    private function syncSpatieRoleIfAvailable(int $userId, string $role, ?int $roleId = null): void
    {
        try {
            if (!Schema::hasTable('roles') || !Schema::hasTable('model_has_roles')) {
                return;
            }

            if ($roleId && DB::table('roles')->where('id', $roleId)->exists()) {
                $targetRoleId = $roleId;
            } else {
                $roleRow = DB::table('roles')->where('name', $role)->first();
                if (!$roleRow) {
                    $targetRoleId = DB::table('roles')->insertGetId([
                        'name'       => $role,
                        'guard_name' => 'web',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $targetRoleId = $roleRow->id;
                }
            }

            DB::table('model_has_roles')->where('model_id', $userId)->delete();
            DB::table('model_has_roles')->insert([
                'role_id'    => $targetRoleId,
                'model_type' => User::class,
                'model_id'   => $userId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Spatie role sync skipped: ' . $e->getMessage());
        }
    }

    private function logWalletHistory(
        int $userId,
        string $wallet,
        string $actionType,
        float $amount,
        float $beforeBalance,
        float $afterBalance,
        string $note,
        string $trxId
    ): void {
        $adminId = Auth::id() ?? 0;
        $sourceLabel = match ($wallet) {
            'drive_balance' => 'drive',
            'bank_balance'  => 'bank',
            default         => 'main',
        };

        try {
            if (Schema::hasTable('wallet_ledgers')) {
                $ledger = [
                    'user_id'        => $userId,
                    'wallet'         => $wallet,
                    'type'           => $actionType === 'add' ? 'credit' : 'debit',
                    'amount'         => $amount,
                    'before_balance' => $beforeBalance,
                    'after_balance'  => $afterBalance,
                    'trx_id'         => $trxId,
                    'note'           => $note,
                    'created_by'     => $adminId,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ];
                $filtered = [];
                foreach ($ledger as $col => $val) {
                    if (Schema::hasColumn('wallet_ledgers', $col)) {
                        $filtered[$col] = $val;
                    }
                }
                if (!empty($filtered)) {
                    DB::table('wallet_ledgers')->insert($filtered);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('wallet_ledgers insert skipped: ' . $e->getMessage());
        }

        try {
            if (Schema::hasTable('balance_transfers')) {
                $row = [
                    'sender_id'   => $actionType === 'add' ? $adminId : $userId,
                    'receiver_id' => $actionType === 'add' ? $userId : $adminId,
                    'amount'      => $amount,
                    'charge'      => 0.00,
                    'source'      => $sourceLabel,
                    'note'        => $note . ' [Before: ' . number_format($beforeBalance, 2) . ' -> After: ' . number_format($afterBalance, 2) . ']',
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ];
                if (Schema::hasColumn('balance_transfers', 'trx_id')) {
                    $row['trx_id'] = $trxId;
                }
                if (Schema::hasColumn('balance_transfers', 'status')) {
                    $row['status'] = 'completed';
                }
                if (Schema::hasColumn('balance_transfers', 'type')) {
                    $row['type'] = $actionType === 'add' ? 'credit' : 'debit';
                }
                if (Schema::hasColumn('balance_transfers', 'before_balance')) {
                    $row['before_balance'] = $beforeBalance;
                }
                if (Schema::hasColumn('balance_transfers', 'after_balance')) {
                    $row['after_balance'] = $afterBalance;
                }

                $filtered = [];
                foreach ($row as $col => $val) {
                    if (Schema::hasColumn('balance_transfers', $col)) {
                        $filtered[$col] = $val;
                    }
                }
                if (!empty($filtered)) {
                    DB::table('balance_transfers')->insert($filtered);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('balance_transfers insert skipped: ' . $e->getMessage());
        }
    }

    private function getRecentWalletHistory(?int $userId = null, int $limit = 60): array
    {
        $history = [];

        if (Schema::hasTable('balance_transfers')) {
            $q = DB::table('balance_transfers')->orderBy('id', 'desc')->limit($limit);
            if ($userId) {
                $q->where(function ($sub) use ($userId) {
                    $sub->where('sender_id', $userId)->orWhere('receiver_id', $userId);
                });
            }
            $rows = $q->get();

            $userIds = [];
            foreach ($rows as $r) {
                if (!empty($r->sender_id)) $userIds[] = (int) $r->sender_id;
                if (!empty($r->receiver_id)) $userIds[] = (int) $r->receiver_id;
            }
            $usersMap = [];
            if (!empty($userIds) && Schema::hasTable('users')) {
                $usersMap = DB::table('users')
                    ->whereIn('id', array_unique($userIds))
                    ->get(['id', 'name', 'username', 'phone'])
                    ->keyBy('id')
                    ->toArray();
            }

            foreach ($rows as $r) {
                $senderId   = (int) ($r->sender_id ?? 0);
                $receiverId = (int) ($r->receiver_id ?? 0);
                $isCredit   = $receiverId > 0 && ($senderId === 0 || ($userId && $receiverId === $userId));
                $targetId   = $isCredit ? $receiverId : ($senderId ?: $receiverId);
                $uObj       = $usersMap[$targetId] ?? null;

                $history[] = [
                    'id'         => (int) $r->id,
                    'trx_id'     => (string) ($r->trx_id ?? ('TRX' . $r->id)),
                    'user_id'    => $targetId,
                    'user_name'  => $uObj ? ($uObj->name . ' (@' . ($uObj->username ?? $targetId) . ')') : ('User #' . $targetId),
                    'wallet'     => strtoupper((string) ($r->source ?? 'MAIN')),
                    'action'     => $isCredit ? 'ADD (+)' : 'DEDUCT (-)',
                    'is_credit'  => $isCredit,
                    'amount'     => round((float) ($r->amount ?? 0), 2),
                    'note'       => (string) ($r->note ?? '-'),
                    'created_at' => isset($r->created_at) ? \Carbon\Carbon::parse($r->created_at)->timezone('Asia/Dhaka')->format('d M Y, h:i A') : '-',
                ];
            }
        }

        return $history;
    }

    private function sendCredentialResetEmail(
        object $user,
        string $siteName,
        ?string $newPin = null,
        ?string $newPassword = null
    ): bool {
        $email = trim((string) ($user->email ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $userName = trim((string) ($user->name ?? $user->username ?? 'Reseller'));
        $username = trim((string) ($user->username ?? $user->phone ?? $email));
        $loginUrl = url('/login');
        $timeBdt  = now('Asia/Dhaka')->format('d M Y, h:i A');

        $lines = [
            "প্রিয় {$userName},",
            "",
            "{$siteName} অ্যাডমিন প্যানেল থেকে আপনার অ্যাকাউন্টের নিরাপত্তা তথ্য রিসেট করা হয়েছে ({$timeBdt})।",
            "লগইন ইউজারনেম / আইডি: {$username}",
            "",
        ];

        if ($newPin !== null) {
            $lines[] = "আপনার নতুন ৪ সংখ্যার Security PIN: {$newPin}";
        }
        if ($newPassword !== null) {
            $lines[] = "আপনার নতুন ৬ সংখ্যার Login Password: {$newPassword}";
        }

        $lines[] = "";
        $lines[] = "লগইন লিংক: {$loginUrl}";
        $lines[] = "নিরাপত্তার স্বার্থে লগইন করার পর প্রয়োজনে আপনার পিন ও পাসওয়ার্ড পরিবর্তন করে নিতে পারেন।";
        $lines[] = "";
        $lines[] = "ধন্যবাদান্তে,";
        $lines[] = $siteName;

        $bodyText = implode("\n", $lines);
        $subject  = "{$siteName} - আপনার পিন / পাসওয়ার্ড রিসেট কোড";

        try {
            Mail::raw($bodyText, function ($message) use ($email, $userName, $subject) {
                $message->to($email, $userName)->subject($subject);
            });
            return true;
        } catch (\Throwable $e) {
            Log::error('Credential reset email failed for user #' . $user->id . ': ' . $e->getMessage());
            return false;
        }
    }

    private function resolveViewName(): string
    {
        foreach ([
            'admin.resellers.index',
            'admin.resellers',
            'admin.users.resellers',
        ] as $viewName) {
            if (view()->exists($viewName)) {
                return $viewName;
            }
        }
        return 'admin.resellers.index';
    }

    public function index(Request $request, ?string $level = null)
    {
        $search       = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $activeLevel  = trim((string) ($level ?? $request->route('level') ?? $request->query('level', '')));
        $branding     = $this->resolveBranding();

        // Build clean levels collection with guaranteed slug & name
        if (Schema::hasTable('reseller_levels')) {
            $dbLevels = DB::table('reseller_levels')->orderBy('id', 'asc')->get();
            $levels = $dbLevels->map(function ($item, $idx) {
                $rawName = trim((string) ($item->name ?? $item->title ?? ''));
                $rawSlug = trim((string) ($item->slug ?? $item->code ?? ''));
                $normSlug = $this->normalizeRole($rawSlug !== '' ? $rawSlug : $rawName);
                $cleanName = $rawName !== '' ? $rawName : (self::HIERARCHY_LEVELS[$normSlug] ?? ucfirst(str_replace('_', ' ', $normSlug)));

                return (object) [
                    'id'   => (int) ($item->id ?? ($idx + 1)),
                    'name' => $cleanName,
                    'slug' => $normSlug,
                ];
            });
        } else {
            $levels = collect();
            $idx = 1;
            foreach (self::HIERARCHY_LEVELS as $slug => $label) {
                $levels->push((object) [
                    'id'   => $idx++,
                    'name' => $label,
                    'slug' => $slug,
                ]);
            }
        }

        $levelsById   = $levels->keyBy('id');
        $levelsBySlug = $levels->keyBy('slug');

        // Build clean roles collection
        if (Schema::hasTable('roles')) {
            $roles = DB::table('roles')->orderBy('id', 'asc')->get()->map(function ($r, $idx) {
                return (object) [
                    'id'   => (int) ($r->id ?? ($idx + 1)),
                    'name' => (string) ($r->name ?? 'retail'),
                ];
            });
        } else {
            $roles = $levels->map(fn ($l) => (object) ['id' => $l->id, 'name' => $l->slug]);
        }
        $rolesById = $roles->keyBy('id');

        $query = User::query();

        // Exclude root super_admin / admin accounts from reseller management list
        if (Schema::hasColumn('users', 'role')) {
            $query->where(function ($sub) {
                $sub->whereNull('role')
                    ->orWhereNotIn(DB::raw('LOWER(role)'), ['super_admin', 'admin']);
            });
        }

        // Search filter
        if ($search !== '') {
            $like = '%' . mb_strtolower($search) . '%';
            $query->where(function ($sub) use ($like, $search) {
                $sub->whereRaw('LOWER(name) LIKE ?', [$like]);
                if (Schema::hasColumn('users', 'username')) {
                    $sub->orWhereRaw('LOWER(username) LIKE ?', [$like]);
                }
                if (Schema::hasColumn('users', 'phone')) {
                    $sub->orWhereRaw('LOWER(phone) LIKE ?', [$like]);
                }
                if (Schema::hasColumn('users', 'email')) {
                    $sub->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                }
                if (is_numeric($search)) {
                    $sub->orWhere('id', (int) $search);
                }
            });
        }

        // Status filter
        if ($statusFilter !== '' && Schema::hasColumn('users', 'status')) {
            $query->whereRaw('LOWER(status) = ?', [strtolower($statusFilter)]);
        }

        // Hierarchy level filter (for /sub-admin, /house, /dgm, /dealer, /seller, /retailer)
        if ($activeLevel !== '') {
            $norm = $this->normalizeRole($activeLevel);
            $matchedLvl = $levelsBySlug->get($norm);
            $aliases = $norm === 'retail' ? ['retail', 'retailer', 'reseller', 'user'] : [$norm];

            $query->where(function ($sub) use ($matchedLvl, $aliases) {
                $hasCondition = false;
                if ($matchedLvl && Schema::hasColumn('users', 'reseller_level_id')) {
                    $sub->orWhere('reseller_level_id', $matchedLvl->id);
                    $hasCondition = true;
                }
                if (Schema::hasColumn('users', 'role')) {
                    $sub->orWhereIn(DB::raw('LOWER(role)'), $aliases);
                    $hasCondition = true;
                }
                if (Schema::hasColumn('users', 'level')) {
                    $sub->orWhereIn(DB::raw('LOWER(level)'), $aliases);
                    $hasCondition = true;
                }
                if (Schema::hasColumn('users', 'user_type')) {
                    $sub->orWhereIn(DB::raw('LOWER(user_type)'), $aliases);
                    $hasCondition = true;
                }
                if (!$hasCondition) {
                    $sub->whereRaw('1 = 1');
                }
            });
        }

        $users = $query->orderBy('id', 'desc')->paginate(25);

        // Enrich every user item so Blade always displays accurate Level Name, Role Name, Status, Phone & Wallets
        $users->getCollection()->transform(function ($user) use ($levelsById, $levelsBySlug, $rolesById) {
            $normSlug = $this->resolveUserRole($user);

            // Resolve readable Level object
            $lvlObj = null;
            if (!empty($user->reseller_level_id) && $levelsById->has((int) $user->reseller_level_id)) {
                $lvlObj = $levelsById->get((int) $user->reseller_level_id);
            } elseif ($levelsBySlug->has($normSlug)) {
                $lvlObj = $levelsBySlug->get($normSlug);
            } else {
                $lvlObj = (object) [
                    'id'   => $user->reseller_level_id ?? null,
                    'name' => self::HIERARCHY_LEVELS[$normSlug] ?? ucfirst(str_replace('_', ' ', $normSlug)),
                    'slug' => $normSlug,
                ];
            }

            if (!$user->relationLoaded('resellerLevel')) {
                $user->setRelation('resellerLevel', $lvlObj);
            } elseif (!$user->resellerLevel) {
                $user->setRelation('resellerLevel', $lvlObj);
            }

            // Resolve readable Role object
            $roleName = null;
            if (!empty($user->role_id) && $rolesById->has((int) $user->role_id)) {
                $roleName = $rolesById->get((int) $user->role_id)->name;
            } elseif (is_string($user->role ?? null) && trim($user->role) !== '') {
                $roleName = trim($user->role);
            } else {
                $roleName = $normSlug;
            }

            if (!$user->relationLoaded('role') || !is_object($user->role)) {
                $user->setRelation('role', (object) [
                    'id'   => $user->role_id ?? null,
                    'name' => $roleName,
                ]);
            }

            // Normalize status so badge never displays 'Unknown'
            $rawStatus = strtolower(trim((string) ($user->status ?? $user->approval_status ?? '')));
            if ($rawStatus === '' && isset($user->is_active)) {
                $rawStatus = ((int) $user->is_active === 1) ? 'active' : 'inactive';
            }
            if (in_array($rawStatus, ['1', 'approved', 'active', 'enabled'], true)) {
                $user->status = 'active';
            } elseif (in_array($rawStatus, ['0', 'inactive', 'disabled'], true)) {
                $user->status = 'inactive';
            } elseif (in_array($rawStatus, ['suspended', 'blocked', 'banned'], true)) {
                $user->status = 'suspended';
            } elseif ($rawStatus === 'pending') {
                $user->status = 'pending';
            } else {
                $user->status = 'active';
            }

            // Normalize phone fallback if stored in mobile column
            if (empty($user->phone) && !empty($user->mobile)) {
                $user->phone = $user->mobile;
            }

            // Normalize numeric wallet balances
            $user->balance       = round((float) ($user->balance ?? 0), 2);
            $user->drive_balance = round((float) ($user->drive_balance ?? 0), 2);
            $user->bank_balance  = round((float) ($user->bank_balance ?? 0), 2);

            return $user;
        });

        // Compute accurate global KPIs across filtered scope (not just current page)
        $kpiQuery = User::query();
        if (Schema::hasColumn('users', 'role')) {
            $kpiQuery->where(function ($sub) {
                $sub->whereNull('role')
                    ->orWhereNotIn(DB::raw('LOWER(role)'), ['super_admin', 'admin']);
            });
        }
        $totalAllResellers = (int) (clone $kpiQuery)->count();
        $totalActiveResellers = Schema::hasColumn('users', 'status')
            ? (int) (clone $kpiQuery)->whereIn(DB::raw('LOWER(status)'), ['active', 'approved', '1'])->count()
            : $totalAllResellers;
        $globalMainBalance = Schema::hasColumn('users', 'balance')
            ? round((float) (clone $kpiQuery)->sum('balance'), 2)
            : 0.00;
        $globalDriveBalance = Schema::hasColumn('users', 'drive_balance')
            ? round((float) (clone $kpiQuery)->sum('drive_balance'), 2)
            : 0.00;

        $walletHistory = $this->getRecentWalletHistory(null, 50);

        return view($this->resolveViewName(), [
            'siteName'             => $branding['siteName'],
            'siteLogo'             => $branding['siteLogo'],
            'users'                => $users,
            'levels'               => $levels,
            'roles'                => $roles,
            'activeLevel'          => $activeLevel,
            'walletHistory'        => $walletHistory,
            'totalAllResellers'    => $totalAllResellers,
            'totalActiveResellers' => $totalActiveResellers,
            'globalMainBalance'    => $globalMainBalance,
            'globalDriveBalance'   => $globalDriveBalance,
        ]);
    }

    public function store(Request $request)
    {
        if (!Schema::hasTable('users')) {
            return back()->withInput()->with('error', 'ডাটাবেজে `users` টেবিল পাওয়া যায়নি।');
        }

        $validated = $request->validate([
            'name'              => ['required', 'string', 'min:2', 'max:120'],
            'username'          => ['required', 'string', 'min:3', 'max:60'],
            'phone'             => ['required', 'string', 'min:10', 'max:20'],
            'email'             => ['nullable', 'email', 'max:150'],
            'password'          => ['required', 'string', 'min:6', 'max:100'],
            'pin'               => ['nullable', 'digits_between:4,6'],
            'reseller_level_id' => ['nullable', 'integer'],
            'role_id'           => ['nullable', 'integer'],
            'role'              => ['nullable', 'string'],
            'parent_id'         => ['nullable', 'integer', 'min:1'],
            'nid_number'        => ['nullable', 'string', 'max:40'],
            'address'           => ['nullable', 'string', 'max:255'],
            'balance'           => ['nullable', 'numeric', 'min:0'],
            'drive_balance'     => ['nullable', 'numeric', 'min:0'],
            'bank_balance'      => ['nullable', 'numeric', 'min:0'],
        ], [
            'name.required'     => 'ইউজারের পূর্ণ নাম দিন।',
            'username.required' => 'ইউজারনেম দিন।',
            'phone.required'    => 'মোবাইল নম্বর দিন।',
            'password.required' => 'পাসওয়ার্ড দিন (কমপক্ষে ৬ অক্ষর)।',
        ]);

        $username = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '', (string) $validated['username']));
        $phone    = trim((string) $validated['phone']);
        $email    = trim((string) ($validated['email'] ?? ''));
        if ($email === '') {
            $email = $username . '@mubkbd.top';
        }

        if (Schema::hasColumn('users', 'username') && DB::table('users')->whereRaw('LOWER(username) = ?', [$username])->exists()) {
            return back()->withInput()->with('error', 'এই ইউজারনেম (' . $username . ') আগে থেকেই ব্যবহৃত হচ্ছে।');
        }
        if (Schema::hasColumn('users', 'phone') && DB::table('users')->where('phone', $phone)->exists()) {
            return back()->withInput()->with('error', 'এই মোবাইল নম্বর (' . $phone . ') দিয়ে আগে থেকেই অ্যাকাউন্ট আছে।');
        }
        if (Schema::hasColumn('users', 'email') && DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower($email)])->exists()) {
            return back()->withInput()->with('error', 'এই ইমেইল (' . $email . ') আগে থেকেই নিবন্ধিত আছে।');
        }

        $levelId  = isset($validated['reseller_level_id']) ? (int) $validated['reseller_level_id'] : null;
        $roleId   = isset($validated['role_id']) ? (int) $validated['role_id'] : null;
        $roleSlug = $this->resolveRoleFromLevelId($levelId)
            ?? $this->normalizeRole((string) ($validated['role'] ?? 'retail'));
        if (in_array($roleSlug, ['super_admin', 'admin'], true)) {
            $roleSlug = 'sub_admin';
        }

        $mainBal  = round((float) ($validated['balance'] ?? 0), 2);
        $driveBal = round((float) ($validated['drive_balance'] ?? 0), 2);
        $bankBal  = round((float) ($validated['bank_balance'] ?? 0), 2);
        $pinPlain = trim((string) ($validated['pin'] ?? '1234')) ?: '1234';

        try {
            $insert = [
                'name'       => trim((string) $validated['name']),
                'password'   => Hash::make((string) $validated['password']),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (Schema::hasColumn('users', 'username')) $insert['username'] = $username;
            if (Schema::hasColumn('users', 'phone')) $insert['phone'] = $phone;
            if (Schema::hasColumn('users', 'email')) $insert['email'] = $email;
            if ($levelId && Schema::hasColumn('users', 'reseller_level_id')) $insert['reseller_level_id'] = $levelId;
            if ($roleId && Schema::hasColumn('users', 'role_id')) $insert['role_id'] = $roleId;
            if (Schema::hasColumn('users', 'role')) $insert['role'] = $roleSlug;
            if (Schema::hasColumn('users', 'user_type')) $insert['user_type'] = $roleSlug;
            if (Schema::hasColumn('users', 'level')) $insert['level'] = $roleSlug;
            if (Schema::hasColumn('users', 'status')) $insert['status'] = 'active';
            if (Schema::hasColumn('users', 'approval_status')) $insert['approval_status'] = 'approved';
            if (Schema::hasColumn('users', 'is_active')) $insert['is_active'] = 1;
            if (Schema::hasColumn('users', 'pin')) $insert['pin'] = Hash::make($pinPlain);
            if (Schema::hasColumn('users', 'balance')) $insert['balance'] = $mainBal;
            if (Schema::hasColumn('users', 'drive_balance')) $insert['drive_balance'] = $driveBal;
            if (Schema::hasColumn('users', 'bank_balance')) $insert['bank_balance'] = $bankBal;
            if (Schema::hasColumn('users', 'nid_number') && !empty($validated['nid_number'])) {
                $insert['nid_number'] = trim((string) $validated['nid_number']);
            }
            if (Schema::hasColumn('users', 'address') && !empty($validated['address'])) {
                $insert['address'] = trim((string) $validated['address']);
            }
            if (Schema::hasColumn('users', 'parent_id')) {
                $insert['parent_id'] = !empty($validated['parent_id'])
                    ? (int) $validated['parent_id']
                    : (Auth::id() ?? null);
            }

            $newUserId = DB::table('users')->insertGetId($insert);
            $this->syncSpatieRoleIfAvailable((int) $newUserId, $roleSlug, $roleId);

            if ($mainBal > 0) {
                $this->logWalletHistory((int) $newUserId, 'balance', 'add', $mainBal, 0.00, $mainBal, 'Initial Main Balance on Account Creation', 'INIT' . strtoupper(Str::random(7)));
            }
            if ($driveBal > 0) {
                $this->logWalletHistory((int) $newUserId, 'drive_balance', 'add', $driveBal, 0.00, $driveBal, 'Initial Drive Balance on Account Creation', 'INIT' . strtoupper(Str::random(7)));
            }
            if ($bankBal > 0) {
                $this->logWalletHistory((int) $newUserId, 'bank_balance', 'add', $bankBal, 0.00, $bankBal, 'Initial Bank Balance on Account Creation', 'INIT' . strtoupper(Str::random(7)));
            }

            return back()->with('success', 'নতুন রিসেলার (' . $insert['name'] . ') সফলভাবে তৈরি হয়েছে!');
        } catch (\Throwable $e) {
            Log::error('Admin Reseller store error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'রিসেলার তৈরি করা যায়নি: ' . $e->getMessage());
        }
    }

    public function update(Request $request, int $id)
    {
        if (!Schema::hasTable('users')) {
            return back()->with('error', '`users` টেবিল পাওয়া যায়নি।');
        }

        $existing = DB::table('users')->where('id', $id)->first();
        if (!$existing) {
            return back()->with('error', 'নির্বাচিত ইউজার পাওয়া যায়নি।');
        }

        $validated = $request->validate([
            'name'              => ['required', 'string', 'min:2', 'max:120'],
            'username'          => ['required', 'string', 'min:3', 'max:60'],
            'phone'             => ['nullable', 'string', 'min:10', 'max:20'],
            'email'             => ['nullable', 'email', 'max:150'],
            'reseller_level_id' => ['nullable', 'integer'],
            'role_id'           => ['nullable', 'integer'],
            'role'              => ['nullable', 'string'],
            'status'            => ['required', 'in:active,pending,inactive,suspended'],
            'parent_id'         => ['nullable', 'integer', 'min:1'],
            'password'          => ['nullable', 'string', 'min:6', 'max:100'],
            'pin'               => ['nullable', 'digits_between:4,6'],
            'nid_number'        => ['nullable', 'string', 'max:40'],
            'address'           => ['nullable', 'string', 'max:255'],
            'balance'           => ['nullable', 'numeric', 'min:0'],
            'drive_balance'     => ['nullable', 'numeric', 'min:0'],
            'bank_balance'      => ['nullable', 'numeric', 'min:0'],
        ]);

        $username = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '', (string) $validated['username']));
        $phone    = trim((string) ($validated['phone'] ?? ''));
        $email    = trim((string) ($validated['email'] ?? ''));

        if (Schema::hasColumn('users', 'username') && DB::table('users')->where('id', '!=', $id)->whereRaw('LOWER(username) = ?', [$username])->exists()) {
            return back()->with('error', 'এই ইউজারনেম (' . $username . ') অন্য ইউজারে ব্যবহৃত হচ্ছে।');
        }
        if ($phone !== '' && Schema::hasColumn('users', 'phone') && DB::table('users')->where('id', '!=', $id)->where('phone', $phone)->exists()) {
            return back()->with('error', 'এই মোবাইল নম্বর (' . $phone . ') অন্য অ্যাকাউন্টে যুক্ত আছে।');
        }
        if ($email !== '' && Schema::hasColumn('users', 'email') && DB::table('users')->where('id', '!=', $id)->whereRaw('LOWER(email) = ?', [strtolower($email)])->exists()) {
            return back()->with('error', 'এই ইমেইল (' . $email . ') অন্য ইউজারে ব্যবহৃত হচ্ছে।');
        }

        $levelId  = isset($validated['reseller_level_id']) ? (int) $validated['reseller_level_id'] : null;
        $roleId   = isset($validated['role_id']) ? (int) $validated['role_id'] : null;
        $roleSlug = $this->resolveRoleFromLevelId($levelId)
            ?? $this->normalizeRole((string) ($validated['role'] ?? $this->resolveUserRole($existing)));
        if (in_array($roleSlug, ['super_admin', 'admin'], true)) {
            $roleSlug = 'sub_admin';
        }

        $status = (string) $validated['status'];

        try {
            DB::transaction(function () use ($id, $existing, $validated, $username, $phone, $email, $levelId, $roleId, $roleSlug, $status) {
                $update = [
                    'name'       => trim((string) $validated['name']),
                    'updated_at' => now(),
                ];

                if (Schema::hasColumn('users', 'username')) $update['username'] = $username;
                if ($phone !== '' && Schema::hasColumn('users', 'phone')) $update['phone'] = $phone;
                if ($email !== '' && Schema::hasColumn('users', 'email')) $update['email'] = $email;
                if ($levelId && Schema::hasColumn('users', 'reseller_level_id')) $update['reseller_level_id'] = $levelId;
                if ($roleId && Schema::hasColumn('users', 'role_id')) $update['role_id'] = $roleId;
                if (Schema::hasColumn('users', 'role')) $update['role'] = $roleSlug;
                if (Schema::hasColumn('users', 'user_type')) $update['user_type'] = $roleSlug;
                if (Schema::hasColumn('users', 'level')) $update['level'] = $roleSlug;
                if (Schema::hasColumn('users', 'status')) $update['status'] = $status;
                if (Schema::hasColumn('users', 'approval_status')) {
                    $update['approval_status'] = $status === 'active' ? 'approved' : $status;
                }
                if (Schema::hasColumn('users', 'is_active')) {
                    $update['is_active'] = $status === 'active' ? 1 : 0;
                }
                if (Schema::hasColumn('users', 'parent_id') && array_key_exists('parent_id', $validated)) {
                    $update['parent_id'] = !empty($validated['parent_id']) ? (int) $validated['parent_id'] : null;
                }
                if (Schema::hasColumn('users', 'nid_number') && array_key_exists('nid_number', $validated)) {
                    $update['nid_number'] = trim((string) ($validated['nid_number'] ?? '')) ?: null;
                }
                if (Schema::hasColumn('users', 'address') && array_key_exists('address', $validated)) {
                    $update['address'] = trim((string) ($validated['address'] ?? '')) ?: null;
                }
                if (!empty($validated['password'])) {
                    $update['password'] = Hash::make((string) $validated['password']);
                }
                if (!empty($validated['pin']) && Schema::hasColumn('users', 'pin')) {
                    $update['pin'] = Hash::make(trim((string) $validated['pin']));
                }

                foreach (['balance', 'drive_balance', 'bank_balance'] as $walletCol) {
                    if (isset($validated[$walletCol]) && Schema::hasColumn('users', $walletCol)) {
                        $oldVal = round((float) ($existing->{$walletCol} ?? 0), 2);
                        $newVal = round((float) $validated[$walletCol], 2);
                        $update[$walletCol] = $newVal;

                        if (abs($newVal - $oldVal) >= 0.01) {
                            $diff = round(abs($newVal - $oldVal), 2);
                            $act  = $newVal > $oldVal ? 'add' : 'deduct';
                            $this->logWalletHistory(
                                $id,
                                $walletCol,
                                $act,
                                $diff,
                                $oldVal,
                                $newVal,
                                'Admin Direct Wallet Edit (' . strtoupper(str_replace('_balance', '', $walletCol)) . ')',
                                'EDT' . strtoupper(Str::random(7))
                            );
                        }
                    }
                }

                DB::table('users')->where('id', $id)->update($update);
                $this->syncSpatieRoleIfAvailable($id, $roleSlug, $roleId);
            });

            return back()->with('success', 'রিসেলার (' . trim((string) $validated['name']) . ') এর সব তথ্য ও ব্যালেন্স আপডেট হয়েছে!');
        } catch (\Throwable $e) {
            Log::error('Admin Reseller update error: ' . $e->getMessage());
            return back()->with('error', 'রিসেলার আপডেট করা যায়নি: ' . $e->getMessage());
        }
    }

    public function adjustBalance(Request $request, int $id)
    {
        if (!Schema::hasTable('users')) {
            return back()->with('error', '`users` টেবিল পাওয়া যায়নি।');
        }

        $validated = $request->validate([
            'wallet'      => ['required', 'in:balance,drive_balance,bank_balance'],
            'action_type' => ['required', 'in:add,deduct'],
            'amount'      => ['required', 'numeric', 'min:1', 'max:5000000'],
            'note'        => ['nullable', 'string', 'max:220'],
        ]);

        $wallet     = (string) $validated['wallet'];
        $actionType = (string) $validated['action_type'];
        $amount     = round((float) $validated['amount'], 2);
        $note       = trim((string) ($validated['note'] ?? ''))
            ?: ('Admin ' . ($actionType === 'add' ? 'Balance Add' : 'Balance Deduct'));

        if (!Schema::hasColumn('users', $wallet)) {
            return back()->with('error', 'ইউজার টেবিলে `' . $wallet . '` কলামটি পাওয়া যায়নি।');
        }

        try {
            $trxId = ($actionType === 'add' ? 'CR' : 'DR') . strtoupper(Str::random(8));

            DB::transaction(function () use ($id, $wallet, $actionType, $amount, $note, $trxId) {
                $lockedUser = User::where('id', $id)->lockForUpdate()->first();
                if (!$lockedUser) {
                    throw new \RuntimeException('নির্বাচিত ইউজার পাওয়া যায়নি।');
                }

                $before = round((float) ($lockedUser->{$wallet} ?? 0), 2);
                if ($actionType === 'deduct' && $before < $amount) {
                    throw new \RuntimeException('ইউজারের ওয়ালেটে পর্যাপ্ত ব্যালেন্স নেই (বর্তমান ব্যালেন্স: ৳' . number_format($before, 2) . ')।');
                }

                $after = $actionType === 'add'
                    ? round($before + $amount, 2)
                    : round($before - $amount, 2);

                DB::table('users')->where('id', $id)->update([
                    $wallet      => $after,
                    'updated_at' => now(),
                ]);

                $this->logWalletHistory($id, $wallet, $actionType, $amount, $before, $after, $note, $trxId);
            });

            $walletLabel = match ($wallet) {
                'drive_balance' => 'Drive Balance',
                'bank_balance'  => 'Bank Balance',
                default         => 'Main Balance',
            };
            $verb = $actionType === 'add' ? 'যোগ (Add)' : 'বিয়োগ (Deduct)';

            return back()->with('success', "{$walletLabel}-এ ৳" . number_format($amount, 2) . " সফলভাবে {$verb} করা হয়েছে এবং হিস্ট্রিতে সংরক্ষিত হয়েছে! (TrxID: {$trxId})");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Admin Reseller balance adjust error: ' . $e->getMessage());
            return back()->with('error', 'ব্যালেন্স আপডেট করা যায়নি: ' . $e->getMessage());
        }
    }

    public function resetCredentials(Request $request, int $id)
    {
        if (!Schema::hasTable('users')) {
            return back()->with('error', '`users` টেবিল পাওয়া যায়নি।');
        }

        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return back()->with('error', 'নির্বাচিত ইউজার পাওয়া যায়নি।');
        }

        $resetType = strtolower(trim((string) $request->input('reset_type', 'both')));
        if (!in_array($resetType, ['pin', 'password', 'both'], true)) {
            $resetType = 'both';
        }

        $newPin      = in_array($resetType, ['pin', 'both'], true)
            ? str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT)
            : null;
        $newPassword = in_array($resetType, ['password', 'both'], true)
            ? str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT)
            : null;

        try {
            $update = ['updated_at' => now()];

            if ($newPin !== null && Schema::hasColumn('users', 'pin')) {
                $update['pin'] = Hash::make($newPin);
            }
            if ($newPassword !== null) {
                $update['password'] = Hash::make($newPassword);
            }

            DB::table('users')->where('id', $id)->update($update);

            $branding = $this->resolveBranding();
            $mailSent = $this->sendCredentialResetEmail($user, $branding['siteName'], $newPin, $newPassword);

            $parts = [];
            if ($newPin !== null) {
                $parts[] = "নতুন ৪ সংখ্যার PIN: {$newPin}";
            }
            if ($newPassword !== null) {
                $parts[] = "নতুন ৬ সংখ্যার Password: {$newPassword}";
            }
            $summary = implode(' | ', $parts);

            if ($mailSent) {
                return back()->with('success', "রিসেট সফল! ({$summary}) — ইউজারের ইমেইলে ({$user->email}) নোটিফিকেশন পাঠানো হয়েছে।");
            }

            return back()->with('success', "রিসেট সফল! ({$summary}) — তবে ইউজারের ইমেইল কনফিগার না থাকায় বা মেইল সার্ভারের কারণে ইমেইল পাঠানো যায়নি।");
        } catch (\Throwable $e) {
            Log::error('Admin Reseller credential reset error: ' . $e->getMessage());
            return back()->with('error', 'পিন/পাসওয়ার্ড রিসেট করা যায়নি: ' . $e->getMessage());
        }
    }

    public function bulkUpdate(Request $request)
    {
        if (!Schema::hasTable('users')) {
            return back()->with('error', '`users` টেবিল পাওয়া যায়নি।');
        }

        $ids = array_filter(array_map('intval', (array) $request->input('ids', [])));
        if (empty($ids)) {
            return back()->with('error', 'প্রথমে অন্তত একজন Reseller নির্বাচন করুন।');
        }

        $update = ['updated_at' => now()];
        if ($request->filled('status') && in_array($request->input('status'), ['active', 'pending', 'inactive', 'suspended'], true)) {
            $st = (string) $request->input('status');
            if (Schema::hasColumn('users', 'status')) $update['status'] = $st;
            if (Schema::hasColumn('users', 'is_active')) $update['is_active'] = $st === 'active' ? 1 : 0;
        }
        if ($request->filled('reseller_level_id') && Schema::hasColumn('users', 'reseller_level_id')) {
            $lvlId = (int) $request->input('reseller_level_id');
            $update['reseller_level_id'] = $lvlId;
            $roleSlug = $this->resolveRoleFromLevelId($lvlId);
            if ($roleSlug && Schema::hasColumn('users', 'role')) {
                $update['role'] = $roleSlug;
            }
        }

        if (count($update) <= 1) {
            return back()->with('error', 'আপডেট করার জন্য স্ট্যাটাস বা লেভেল নির্বাচন করুন।');
        }

        DB::table('users')->whereIn('id', $ids)->update($update);

        return back()->with('success', count($ids) . ' জন রিসেলারের তথ্য একসাথে আপডেট করা হয়েছে!');
    }

    public function bulkDestroy(Request $request)
    {
        if (!Schema::hasTable('users')) {
            return back()->with('error', '`users` টেবিল পাওয়া যায়নি।');
        }

        $ids = array_filter(array_map('intval', (array) $request->input('ids', [])));
        if (empty($ids)) {
            return back()->with('error', 'ডিলিট করার জন্য অন্তত একজন Reseller নির্বাচন করুন।');
        }

        $authId  = Auth::id() ?? 0;
        $safeIds = [];

        $targets = DB::table('users')->whereIn('id', $ids)->get();
        foreach ($targets as $t) {
            if ((int) $t->id === (int) $authId) {
                continue;
            }
            if (in_array($this->resolveUserRole($t), ['super_admin', 'admin'], true)) {
                continue;
            }
            $safeIds[] = (int) $t->id;
        }

        if (empty($safeIds)) {
            return back()->with('error', 'নির্বাচিত অ্যাকাউন্টগুলো ডিলিটযোগ্য নয়।');
        }

        if (Schema::hasTable('model_has_roles')) {
            DB::table('model_has_roles')->whereIn('model_id', $safeIds)->delete();
        }
        DB::table('users')->whereIn('id', $safeIds)->delete();

        return back()->with('success', count($safeIds) . ' জন Reseller সফলভাবে ডিলিট করা হয়েছে।');
    }

    public function destroy(int $id)
    {
        if (!Schema::hasTable('users')) {
            return back()->with('error', '`users` টেবিল পাওয়া যায়নি।');
        }

        if (Auth::check() && (int) Auth::id() === $id) {
            return back()->with('error', 'নিজের লগইন করা অ্যাডমিন অ্যাকাউন্ট ডিলিট করা যাবে না।');
        }

        $target = DB::table('users')->where('id', $id)->first();
        if (!$target) {
            return back()->with('error', 'ইউজার পাওয়া যায়নি।');
        }

        if (in_array($this->resolveUserRole($target), ['super_admin', 'admin'], true)) {
            return back()->with('error', 'Admin/Super Admin অ্যাকাউন্ট ডিলিট করা যাবে না।');
        }

        try {
            if (Schema::hasTable('model_has_roles')) {
                DB::table('model_has_roles')->where('model_id', $id)->delete();
            }
            DB::table('users')->where('id', $id)->delete();

            return back()->with('success', 'ইউজার/রিসেলার অ্যাকাউন্ট সফলভাবে ডিলিট করা হয়েছে।');
        } catch (\Throwable $e) {
            Log::error('Admin Reseller delete error: ' . $e->getMessage());
            return back()->with('error', 'ইউজার ডিলিট করা যায়নি: ' . $e->getMessage());
        }
    }
}
