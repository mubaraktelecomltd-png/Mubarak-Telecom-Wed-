<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AddMoneyRequest;
use App\Models\GatewayTransaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HistoryController extends Controller
{
    /**
     * Load site name and logo from database general/site settings if available.
     */
    private function resolveSiteBranding(): array
    {
        $siteName = null;
        $logoUrl = null;

        $candidateTables = ['general_settings', 'site_settings', 'settings', 'app_settings'];
        foreach ($candidateTables as $table) {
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
     * Detect whether a gateway transaction is an account registration fee (not a wallet deposit).
     */
    private function isRegistrationPayment(object $gtx): bool
    {
        $invoice = strtoupper(trim((string) ($gtx->invoice_id ?? '')));
        if ($invoice !== '' && (str_starts_with($invoice, 'REG-') || str_starts_with($invoice, 'REG_'))) {
            return true;
        }

        foreach (['purpose', 'type', 'payment_type', 'category', 'remarks', 'note'] as $col) {
            if (isset($gtx->{$col}) && trim((string) $gtx->{$col}) !== '') {
                $val = strtolower(trim((string) $gtx->{$col}));
                if (str_contains($val, 'reg') || str_contains($val, 'signup') || str_contains($val, 'activation')) {
                    return true;
                }
            }
        }

        return false;
    }

    public function index(Request $request)
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $uid = (int) $user->id;
        $category = strtolower(trim((string) $request->query('category', '')));
        $search = trim((string) $request->query('q', ''));
        $branding = $this->resolveSiteBranding();

        $categories = [
            ['key' => 'all',       'label' => 'All History', 'icon' => 'history', 'bg' => 'linear-gradient(135deg,#f43f5e,#e11d48)'],
            ['key' => 'payment',   'label' => 'Payment',     'icon' => 'send',    'bg' => 'linear-gradient(135deg,#6366f1,#4f46e5)'],
            ['key' => 'flexiload', 'label' => 'Flexiload',   'icon' => 'mobile',  'bg' => 'linear-gradient(135deg,#38bdf8,#0284c7)'],
            ['key' => 'package',   'label' => 'Package',     'icon' => 'layers',  'bg' => 'linear-gradient(135deg,#60a5fa,#2563eb)'],
            ['key' => 'bkash',     'label' => 'B banking',   'icon' => 'bkash',   'bg' => 'linear-gradient(135deg,#ec4899,#db2777)'],
            ['key' => 'nagad',     'label' => 'Nagad',       'icon' => 'nagad',   'bg' => 'linear-gradient(135deg,#fb923c,#ea580c)'],
            ['key' => 'rocket',    'label' => 'ROCKET',      'icon' => 'rocket',  'bg' => 'linear-gradient(135deg,#a855f7,#7e22ce)'],
            ['key' => 'pay_bill',  'label' => 'Pay Bill',    'icon' => 'bill',    'bg' => 'linear-gradient(135deg,#34d399,#059669)'],
        ];

        $rawEvents = [];

        // 1. User-Scoped Balance Transfers (Send Money / Received Money)
        if (Schema::hasTable('balance_transfers')) {
            $transfers = DB::table('balance_transfers')
                ->where(function ($q) use ($uid) {
                    $q->where('sender_id', $uid)
                        ->orWhere('receiver_id', $uid);
                })
                ->orderBy('id', 'asc')
                ->limit(300)
                ->get();

            $otherIds = $transfers->map(fn ($r) => (int) $r->sender_id === $uid ? (int) $r->receiver_id : (int) $r->sender_id)
                ->filter()
                ->unique()
                ->values();

            $otherUsers = User::whereIn('id', $otherIds)->get()->keyBy('id');

            foreach ($transfers as $tr) {
                $isSender = (int) $tr->sender_id === $uid;
                $otherId = $isSender ? (int) $tr->receiver_id : (int) $tr->sender_id;
                $otherUser = $otherUsers->get($otherId);

                $partyTitle = $otherUser?->username
                    ?: ($otherUser?->phone ?: ($otherUser?->name ?: ('User #' . $otherId)));

                $amt = round((float) ($tr->amount ?? 0), 2);
                $charge = round((float) ($tr->charge ?? $tr->service_charge ?? $tr->fee ?? 0), 2);
                $totalDebit = round($amt + $charge, 2);

                $fromWallet = strtolower((string) ($tr->source ?? 'main'));
                if (!in_array($fromWallet, ['main', 'drive'], true)) {
                    $fromWallet = 'main';
                }

                $toWallet = strtolower((string) ($tr->to_wallet ?? $tr->target_wallet ?? $fromWallet));
                if (!in_array($toWallet, ['main', 'drive'], true)) {
                    $toWallet = 'main';
                }

                $affectedWallet = $isSender ? $fromWallet : $toWallet;
                $delta = $isSender ? -$totalDebit : $amt;
                $statusRaw = strtolower((string) ($tr->status ?? 'completed'));
                $isSettled = in_array($statusRaw, ['completed', 'approved', 'success', 'paid', 'sent', 'received'], true);

                $trxRef = (string) ($tr->trx_id ?? $tr->reference ?? ('TRF-' . $tr->id));
                $adminNote = (string) ($tr->admin_note ?? $tr->reject_reason ?? $tr->cancel_reason ?? '');
                $userNote = (string) ($tr->note ?? '');

                $ts = $tr->created_at ? strtotime((string) $tr->created_at) : 0;

                $rawEvents[] = [
                    'id'              => 'tr_' . $tr->id,
                    'category'        => 'payment',
                    'icon_type'       => 'transfer',
                    'title'           => $partyTitle . ' • ' . ($isSender ? 'Send Money' : 'Received Money'),
                    'subtitle'        => $isSender
                        ? ('From ' . strtoupper($fromWallet) . ' → To ' . strtoupper($toWallet) . ($charge > 0 ? ' (Charge: ৳' . number_format($charge, 2) . ')' : ''))
                        : ('Received in ' . strtoupper($toWallet) . ' Wallet'),
                    'date_text'       => $ts ? date('j F Y h:i A', $ts) : now()->format('j F Y h:i A'),
                    'trx_id'          => $trxRef,
                    'note_text'       => $userNote !== '' ? $userNote : ($isSender ? 'Balance Transfer' : 'Incoming Transfer'),
                    'admin_note'      => $adminNote,
                    'status_text'     => $isSettled ? ($isSender ? 'Sent' : 'Received') : ucfirst($statusRaw),
                    'status_color'    => $isSettled ? ($isSender ? '#dc2626' : '#0284c7') : '#d97706',
                    'is_credit'       => !$isSender,
                    'amount'          => $isSender ? $totalDebit : $amt,
                    'wallet'          => $affectedWallet,
                    'delta'           => $isSettled ? $delta : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $ts,
                    'sort_tie'        => 100000 + (int) $tr->id,
                ];
            }
        }

        // 2. User-Scoped Manual / Request Add Money
        if (Schema::hasTable('add_money_requests')) {
            $addReqs = AddMoneyRequest::where('user_id', $uid)
                ->orderBy('id', 'asc')
                ->limit(300)
                ->get();

            foreach ($addReqs as $req) {
                $prov = strtolower((string) ($req->provider ?? ''));
                $cat = in_array($prov, ['bkash', 'nagad', 'rocket'], true) ? $prov : 'payment';
                $creditAmt = round((float) ($req->total_credit ?? $req->amount ?? 0), 2);
                $st = strtolower((string) ($req->status ?? 'pending'));
                $isSettled = in_array($st, ['completed', 'approved', 'success', 'paid'], true);

                $wallet = strtolower((string) ($req->wallet_type ?? 'main'));
                if (!in_array($wallet, ['main', 'drive'], true)) {
                    $wallet = 'main';
                }

                $adminNote = (string) ($req->admin_note ?? $req->reject_reason ?? '');
                $ts = $req->created_at ? $req->created_at->timestamp : 0;

                $rawEvents[] = [
                    'id'              => 'add_' . $req->id,
                    'category'        => $cat,
                    'icon_type'       => 'deposit',
                    'title'           => strtoupper((string) ($req->provider ?: ($req->mode ?: 'Add Money'))) . ' • Add Money',
                    'subtitle'        => 'Deposit to ' . strtoupper($wallet) . ' Wallet',
                    'date_text'       => $ts ? $req->created_at->format('j F Y h:i A') : '',
                    'trx_id'          => (string) ($req->trx_id ?? ('ADD-' . $req->id)),
                    'note_text'       => $req->sender_number ? ('Sender: ' . $req->sender_number) : 'Wallet Deposit',
                    'admin_note'      => $adminNote,
                    'status_text'     => $isSettled ? 'Completed' : ucfirst($st),
                    'status_color'    => $isSettled ? '#0284c7' : (in_array($st, ['failed', 'cancelled', 'rejected'], true) ? '#dc2626' : '#d97706'),
                    'is_credit'       => true,
                    'amount'          => $creditAmt,
                    'wallet'          => $wallet,
                    'delta'           => $isSettled ? $creditAmt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $ts,
                    'sort_tie'        => 200000 + (int) $req->id,
                ];
            }
        }

        // 3. User-Scoped Gateway Wallet Deposits (Exclude Registration Fee invoices like REG-...)
        if (Schema::hasTable('gateway_transactions')) {
            $gwTxs = GatewayTransaction::where('user_id', $uid)
                ->orderBy('id', 'asc')
                ->limit(300)
                ->get();

            foreach ($gwTxs as $gtx) {
                if ($this->isRegistrationPayment($gtx)) {
                    continue;
                }

                $gwStatus = strtoupper((string) ($gtx->gateway_status ?? 'PENDING'));
                $isSettled = in_array($gwStatus, ['COMPLETED', 'SUCCESS', 'PAID'], true);
                $creditAmt = round((float) ($gtx->total_credit ?? $gtx->amount ?? 0), 2);

                $wallet = strtolower((string) ($gtx->wallet_type ?? 'main'));
                if (!in_array($wallet, ['main', 'drive'], true)) {
                    $wallet = 'main';
                }

                $ts = $gtx->created_at ? $gtx->created_at->timestamp : 0;

                $rawEvents[] = [
                    'id'              => 'gw_' . $gtx->id,
                    'category'        => 'payment',
                    'icon_type'       => 'deposit',
                    'title'           => 'Auto Add Money • Gateway',
                    'subtitle'        => 'Credit to ' . strtoupper($wallet) . ' Wallet',
                    'date_text'       => $ts ? $gtx->created_at->format('j F Y h:i A') : '',
                    'trx_id'          => (string) ($gtx->invoice_id ?? ('GW-' . $gtx->id)),
                    'note_text'       => 'Online Gateway Deposit',
                    'admin_note'      => '',
                    'status_text'     => $isSettled ? 'Completed' : ucfirst(strtolower($gwStatus)),
                    'status_color'    => $isSettled ? '#0284c7' : (in_array($gwStatus, ['FAILED', 'CANCELLED', 'CANCELED', 'EXPIRED'], true) ? '#dc2626' : '#d97706'),
                    'is_credit'       => true,
                    'amount'          => $creditAmt,
                    'wallet'          => $wallet,
                    'delta'           => $isSettled ? $creditAmt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $ts,
                    'sort_tie'        => 300000 + (int) $gtx->id,
                ];
            }
        }

        // 4. User-Scoped Flexiload / Drive Pack / Regular Pack / Mobile Banking / Pay Bill
        $extraSources = [
            ['table' => 'flexiload_orders',     'category' => 'flexiload', 'icon_type' => 'mobile',  'title_suffix' => 'Flexiload',      'default_wallet' => 'main',  'tie' => 400000],
            ['table' => 'recharges',            'category' => 'flexiload', 'icon_type' => 'mobile',  'title_suffix' => 'Flexiload',      'default_wallet' => 'main',  'tie' => 450000],
            ['table' => 'drive_orders',         'category' => 'package',   'icon_type' => 'package', 'title_suffix' => 'Drive Pack',     'default_wallet' => 'drive', 'tie' => 500000],
            ['table' => 'regular_pack_orders',  'category' => 'package',   'icon_type' => 'package', 'title_suffix' => 'Regular Pack',   'default_wallet' => 'main',  'tie' => 550000],
            ['table' => 'mobile_banking_orders','category' => 'bkash',     'icon_type' => 'mobile',  'title_suffix' => 'Mobile Banking', 'default_wallet' => 'main',  'tie' => 570000],
            ['table' => 'bill_payments',        'category' => 'pay_bill',  'icon_type' => 'bill',    'title_suffix' => 'Pay Bill',       'default_wallet' => 'main',  'tie' => 600000],
        ];

        foreach ($extraSources as $src) {
            if (!Schema::hasTable($src['table']) || !Schema::hasColumn($src['table'], 'user_id')) {
                continue;
            }
            $rows = DB::table($src['table'])
                ->where('user_id', $uid)
                ->orderBy('id', 'asc')
                ->limit(300)
                ->get();

            foreach ($rows as $row) {
                $amt = round((float) ($row->total_amount ?? $row->amount ?? $row->price ?? 0), 2);
                $numOrTitle = (string) ($row->number ?? $row->phone ?? $row->account_number ?? $src['title_suffix']);
                $stRaw = strtolower((string) ($row->status ?? 'completed'));
                $isCancelledOrFailed = in_array($stRaw, ['failed', 'cancelled', 'canceled', 'rejected', 'refunded'], true);
                $isSettled = !$isCancelledOrFailed;

                $cat = $src['category'];
                if (isset($row->provider)) {
                    $p = strtolower((string) $row->provider);
                    if (in_array($p, ['bkash', 'nagad', 'rocket'], true)) {
                        $cat = $p;
                    }
                }

                $wallet = strtolower((string) ($row->wallet_type ?? $row->source ?? $src['default_wallet']));
                if (!in_array($wallet, ['main', 'drive'], true)) {
                    $wallet = $src['default_wallet'];
                }

                $adminNote = (string) (
                    $row->admin_note
                    ?? $row->cancel_reason
                    ?? $row->reject_reason
                    ?? $row->note
                    ?? ''
                );

                $packOrOp = (string) ($row->pack_name ?? $row->operator ?? $row->package_name ?? $src['title_suffix']);
                $trxRef = (string) ($row->trx_id ?? $row->reference ?? $row->order_id ?? (strtoupper($src['category']) . '-' . ($row->id ?? '')));
                $ts = isset($row->created_at) ? strtotime((string) $row->created_at) : 0;

                $rawEvents[] = [
                    'id'              => $src['category'] . '_' . ($row->id ?? uniqid()),
                    'category'        => $cat,
                    'icon_type'       => $src['icon_type'],
                    'title'           => $numOrTitle . ' • ' . $src['title_suffix'],
                    'subtitle'        => $packOrOp . ' (' . strtoupper($wallet) . ')',
                    'date_text'       => $ts ? date('j F Y h:i A', $ts) : '',
                    'trx_id'          => $trxRef,
                    'note_text'       => $packOrOp,
                    'admin_note'      => $adminNote,
                    'status_text'     => ucfirst($stRaw),
                    'status_color'    => $isSettled ? '#0284c7' : '#dc2626',
                    'is_credit'       => false,
                    'amount'          => $amt,
                    'wallet'          => $wallet,
                    'delta'           => $isSettled ? -$amt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $ts,
                    'sort_tie'        => $src['tie'] + (int) ($row->id ?? 0),
                ];
            }
        }

        // Sort newest-first and reconstruct exact step-by-step balances ONLY for settled wallet transactions
        usort($rawEvents, function ($a, $b) {
            if ($a['sort_ts'] === $b['sort_ts']) {
                return $b['sort_tie'] <=> $a['sort_tie'];
            }
            return $b['sort_ts'] <=> $a['sort_ts'];
        });

        $runningBalances = [
            'main'  => round((float) ($user->balance ?? 0), 2),
            'drive' => round((float) ($user->drive_balance ?? 0), 2),
        ];

        $computedItems = [];
        foreach ($rawEvents as $ev) {
            $w = $ev['wallet'];

            if ($ev['affects_balance']) {
                $after = $runningBalances[$w];
                $before = round($after - $ev['delta'], 2);
                $runningBalances[$w] = $before;

                $opSign = $ev['is_credit'] ? '+' : '−';
                $ev['before_balance'] = $before;
                $ev['after_balance']  = $after;
                $ev['math_prefix']    = '৳' . number_format($before, 2) . ' ' . $opSign . ' ৳' . number_format($ev['amount'], 2) . ' = ';
                $ev['math_after']     = '৳' . number_format($after, 2);
                $ev['math_unchanged'] = false;
            } else {
                $currentW = $runningBalances[$w];
                $ev['before_balance'] = $currentW;
                $ev['after_balance']  = $currentW;
                $ev['math_prefix']    = 'Balance unchanged (' . strtoupper($w) . '): ';
                $ev['math_after']     = '৳' . number_format($currentW, 2);
                $ev['math_unchanged'] = true;
            }

            $computedItems[] = $ev;
        }

        $items = collect($computedItems);

        $showMenuGrid = ($category === '');
        $filteredItems = $items;

        if (!$showMenuGrid && $category !== 'all') {
            $filteredItems = $filteredItems->filter(fn ($entry) => $entry['category'] === $category)->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filteredItems = $filteredItems->filter(function ($entry) use ($needle) {
                return str_contains(mb_strtolower($entry['title']), $needle)
                    || str_contains(mb_strtolower($entry['subtitle']), $needle)
                    || str_contains(mb_strtolower($entry['trx_id']), $needle)
                    || str_contains(mb_strtolower($entry['note_text']), $needle)
                    || str_contains(mb_strtolower($entry['admin_note']), $needle)
                    || str_contains(mb_strtolower($entry['status_text']), $needle)
                    || str_contains(mb_strtolower($entry['date_text']), $needle)
                    || str_contains(mb_strtolower($entry['wallet']), $needle)
                    || str_contains(mb_strtolower((string) $entry['amount']), $needle);
            })->values();
        }

        $activeCategoryObj = collect($categories)->firstWhere('key', $category);

        return view('user.history', [
            'user'               => $user,
            'siteName'           => $branding['siteName'],
            'logoUrl'            => $branding['logoUrl'],
            'categories'         => $categories,
            'showMenuGrid'       => $showMenuGrid,
            'activeCategory'     => $category,
            'activeCategoryName' => $activeCategoryObj['label'] ?? 'All History',
            'searchQuery'        => $search,
            'transactions'       => $filteredItems,
        ]);
    }
}
