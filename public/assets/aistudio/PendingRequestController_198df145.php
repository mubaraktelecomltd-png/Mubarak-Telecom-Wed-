<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class PendingRequestController extends Controller
{
    private const ALLOWED_CATEGORIES = [
        'all',
        'recharge',
        'drive',
        'regular',
        'internet',
        'voice',
        'sms',
        'bill',
        'mfs',
        'add_money',
        'registration',
    ];

    private const ALLOWED_STATUSES = [
        'pending',
        'processing',
        'dispatched',
        'pending_approval',
        'pending_payment',
        'all_pending',
    ];

    private const OFFER_CATEGORIES = [
        'drive',
        'regular',
        'internet',
        'voice',
        'sms',
        'bill',
    ];

    /** @var array<string, bool> */
    private array $tableExistsCache = [];

    /** @var array<string, array<int, string>> */
    private array $tableColumnsCache = [];

    public function index(Request $request): View
    {
        $category = strtolower(trim((string) $request->get('category', 'all')));
        if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
            $category = 'all';
        }

        $search = trim((string) $request->get('search', ''));
        $statusFilter = strtolower(trim((string) $request->get('status', 'pending')));
        if (!in_array($statusFilter, self::ALLOWED_STATUSES, true)) {
            $statusFilter = 'pending';
        }

        $items = collect();
        $counts = array_fill_keys(self::ALLOWED_CATEGORIES, 0);

        // 1. Mobile Recharge (modem_recharge_queue)
        if ($this->hasTable('modem_recharge_queue')) {
            $q = DB::table('modem_recharge_queue as mrq')
                ->leftJoin('users as u', 'u.id', '=', 'mrq.user_id')
                ->select($this->existingSelects('modem_recharge_queue', 'mrq', [
                    'id', 'user_id', 'trx_id', 'channel_type', 'channel_code', 'source_number',
                    'phone', 'operator', 'sim_type', 'amount', 'status', 'provider_trx',
                    'failure_reason', 'created_at',
                ], ['u.name as user_name', 'u.phone as user_phone']));

            $this->applyStatusFilter($q, 'mrq.status', $statusFilter, ['pending', 'dispatched'], 'pending');

            foreach ($q->orderByDesc('mrq.id')->limit(300)->get() as $r) {
                $counts['recharge']++;
                $items->push([
                    'key' => 'recharge_' . $r->id,
                    'source_table' => 'modem_recharge_queue',
                    'id' => (int) $r->id,
                    'category' => 'recharge',
                    'category_label' => $this->categoryLabel('recharge'),
                    'service_label' => strtoupper((string) (($r->operator ?? '') ?: ($r->channel_code ?? 'RECHARGE'))),
                    'type_label' => strtoupper((string) (($r->sim_type ?? '') ?: ($r->channel_type ?? 'prepaid'))),
                    'ref_code' => (string) (($r->trx_id ?? '') ?: ('MRQ-' . $r->id)),
                    'user_id' => !empty($r->user_id) ? (int) $r->user_id : null,
                    'user_name' => ($r->user_name ?? '') ?: ('User #' . ($r->user_id ?? 0)),
                    'user_phone' => (string) ($r->user_phone ?? ''),
                    'target' => (string) ($r->phone ?? '-'),
                    'sub_target' => !empty($r->source_number) ? ('SIM: ' . $r->source_number) : null,
                    'amount' => (float) ($r->amount ?? 0),
                    'extra_amount' => 0.0,
                    'total_amount' => (float) ($r->amount ?? 0),
                    'status' => (string) ($r->status ?? 'pending'),
                    'meta' => 'Channel: ' . ($r->channel_code ?? '-') . (!empty($r->provider_trx) ? ' | Trx: ' . $r->provider_trx : ''),
                    'created_at' => $r->created_at ?? null,
                ]);
            }
        }

        // 2. Drive, Regular, Internet, Voice, SMS, Bill (offer_orders)
        if ($this->hasTable('offer_orders')) {
            $hasOfferCategory = $this->hasColumn('offer_orders', 'offer_category');
            $q = DB::table('offer_orders as oo')
                ->leftJoin('users as u', 'u.id', '=', 'oo.user_id')
                ->select($this->existingSelects('offer_orders', 'oo', [
                    'id', 'order_number', 'user_id', 'offer_type', 'offer_category',
                    'operator_name', 'phone', 'package_name', 'amount', 'commission',
                    'wallet_type', 'status', 'reference_id', 'admin_reason', 'created_at',
                ], ['u.name as user_name', 'u.phone as user_phone']));

            $this->applyStatusFilter($q, 'oo.status', $statusFilter, ['pending', 'processing'], 'pending');

            foreach ($q->orderByDesc('oo.id')->limit(300)->get() as $r) {
                $rawType = strtolower(trim((string) ($hasOfferCategory && !empty($r->offer_category) ? $r->offer_category : ($r->offer_type ?? 'drive'))));
                $mappedCategory = match ($rawType) {
                    'regular' => 'regular',
                    'internet', 'data' => 'internet',
                    'voice', 'minute', 'minutes' => 'voice',
                    'sms' => 'sms',
                    'bill', 'pay_bill', 'paybill', 'utility' => 'bill',
                    default => 'drive',
                };

                $counts[$mappedCategory]++;
                $items->push([
                    'key' => $mappedCategory . '_' . $r->id,
                    'source_table' => 'offer_orders',
                    'id' => (int) $r->id,
                    'category' => $mappedCategory,
                    'category_label' => $this->categoryLabel($mappedCategory),
                    'service_label' => strtoupper((string) (($r->operator_name ?? '') ?: 'OFFER')),
                    'type_label' => strtoupper((string) (($r->wallet_type ?? '') ?: 'main')),
                    'ref_code' => (string) (($r->order_number ?? '') ?: ('ORD-' . $r->id)),
                    'user_id' => !empty($r->user_id) ? (int) $r->user_id : null,
                    'user_name' => ($r->user_name ?? '') ?: ('User #' . ($r->user_id ?? 0)),
                    'user_phone' => (string) ($r->user_phone ?? ''),
                    'target' => (string) ($r->phone ?? '-'),
                    'sub_target' => (string) ($r->package_name ?? ''),
                    'amount' => (float) ($r->amount ?? 0),
                    'extra_amount' => (float) ($r->commission ?? 0),
                    'total_amount' => (float) ($r->amount ?? 0),
                    'status' => (string) ($r->status ?? 'pending'),
                    'meta' => !empty($r->reference_id) ? ('Ref: ' . $r->reference_id) : 'Wallet: ' . ($r->wallet_type ?? 'main'),
                    'created_at' => $r->created_at ?? null,
                ]);
            }
        }

        // 3. Add Money (add_money_requests)
        if ($this->hasTable('add_money_requests')) {
            $q = DB::table('add_money_requests as am')
                ->leftJoin('users as u', 'u.id', '=', 'am.user_id')
                ->select($this->existingSelects('add_money_requests', 'am', [
                    'id', 'user_id', 'mode', 'provider', 'wallet_type', 'sender_number',
                    'trx_id', 'amount', 'bonus_amount', 'total_credit', 'status', 'created_at',
                ], ['u.name as user_name', 'u.phone as user_phone']));

            $this->applyStatusFilter($q, 'am.status', $statusFilter, ['pending', 'processing'], 'pending');

            foreach ($q->orderByDesc('am.id')->limit(300)->get() as $r) {
                $counts['add_money']++;
                $amt = (float) ($r->amount ?? 0);
                $bonus = (float) ($r->bonus_amount ?? 0);
                $total = (float) (($r->total_credit ?? 0) > 0 ? $r->total_credit : ($amt + $bonus));

                $items->push([
                    'key' => 'add_money_' . $r->id,
                    'source_table' => 'add_money_requests',
                    'id' => (int) $r->id,
                    'category' => 'add_money',
                    'category_label' => $this->categoryLabel('add_money'),
                    'service_label' => strtoupper((string) (($r->provider ?? '') ?: 'ADD MONEY')),
                    'type_label' => strtoupper((string) (($r->wallet_type ?? '') ?: 'main')),
                    'ref_code' => (string) (($r->trx_id ?? '') ?: ('AM-' . $r->id)),
                    'user_id' => !empty($r->user_id) ? (int) $r->user_id : null,
                    'user_name' => ($r->user_name ?? '') ?: ('User #' . ($r->user_id ?? 0)),
                    'user_phone' => (string) ($r->user_phone ?? ''),
                    'target' => (string) (($r->sender_number ?? '') ?: '-'),
                    'sub_target' => 'Mode: ' . ($r->mode ?? 'personal_auto'),
                    'amount' => $amt,
                    'extra_amount' => $bonus,
                    'total_amount' => $total,
                    'status' => (string) ($r->status ?? 'pending'),
                    'meta' => 'Wallet: ' . ($r->wallet_type ?? 'main'),
                    'created_at' => $r->created_at ?? null,
                ]);
            }
        }

        // 4. Registration Requests (registration_requests)
        if ($this->hasTable('registration_requests')) {
            $q = DB::table('registration_requests as rr')->select('rr.*');

            if ($this->hasColumn('registration_requests', 'status')) {
                if ($statusFilter === 'all_pending') {
                    $q->whereIn('rr.status', ['pending_approval', 'pending_payment', 'pending']);
                } elseif ($statusFilter === 'pending') {
                    $q->where('rr.status', 'pending_approval');
                } else {
                    $q->where('rr.status', $statusFilter);
                }
            }

            foreach ($q->orderByDesc('rr.id')->limit(300)->get() as $r) {
                $counts['registration']++;

                $applicantName = $this->firstNonEmpty($r, ['name', 'full_name', 'applicant_name', 'display_name'], 'Applicant #' . $r->id);
                $username = $this->firstNonEmpty($r, ['username', 'user_name'], '-');
                $email = $this->firstNonEmpty($r, ['email'], '');
                $phone = $this->firstNonEmpty($r, ['phone', 'mobile', 'contact_number'], '');
                $nid = $this->firstNonEmpty($r, ['nid_number', 'nid'], '');
                $fee = (float) ($r->registration_fee ?? $r->fee ?? $r->amount ?? 0);
                $paymentMode = $this->firstNonEmpty($r, ['payment_mode', 'payment_method'], 'REG');
                $paymentRef = $this->firstNonEmpty($r, ['payment_ref', 'trx_id', 'transaction_id'], 'REG-' . $r->id);
                $isPaid = !empty($r->is_paid);

                $subTargetParts = array_filter([
                    $email !== '' ? $email : null,
                    $nid !== '' ? 'NID: ' . $nid : null,
                ]);

                $items->push([
                    'key' => 'registration_' . $r->id,
                    'source_table' => 'registration_requests',
                    'id' => (int) $r->id,
                    'category' => 'registration',
                    'category_label' => $this->categoryLabel('registration'),
                    'service_label' => strtoupper($paymentMode),
                    'type_label' => $isPaid ? 'PAID' : 'UNPAID',
                    'ref_code' => $paymentRef,
                    'user_id' => !empty($r->created_user_id) ? (int) $r->created_user_id : null,
                    'user_name' => $applicantName,
                    'user_phone' => $phone,
                    'target' => $phone !== '' ? $phone : '-',
                    'sub_target' => !empty($subTargetParts) ? implode(' | ', $subTargetParts) : null,
                    'amount' => $fee,
                    'extra_amount' => 0.0,
                    'total_amount' => $fee,
                    'status' => (string) ($r->status ?? 'pending_approval'),
                    'meta' => 'Username: ' . $username,
                    'created_at' => $r->created_at ?? null,
                ]);
            }
        }

        // 5. Optional MFS table (mobile_banking_requests)
        if ($this->hasTable('mobile_banking_requests')) {
            $q = DB::table('mobile_banking_requests as mb')
                ->leftJoin('users as u', 'u.id', '=', 'mb.user_id')
                ->select(['mb.*', 'u.name as user_name', 'u.phone as user_phone']);

            $this->applyStatusFilter($q, 'mb.status', $statusFilter, ['pending', 'processing'], 'pending');

            foreach ($q->orderByDesc('mb.id')->limit(200)->get() as $r) {
                $counts['mfs']++;
                $items->push([
                    'key' => 'mfs_' . $r->id,
                    'source_table' => 'mobile_banking_requests',
                    'id' => (int) $r->id,
                    'category' => 'mfs',
                    'category_label' => $this->categoryLabel('mfs'),
                    'service_label' => strtoupper((string) (($r->service ?? '') ?: 'MFS')),
                    'type_label' => strtoupper((string) (($r->type ?? '') ?: 'request')),
                    'ref_code' => 'MFS-' . $r->id,
                    'user_id' => !empty($r->user_id) ? (int) $r->user_id : null,
                    'user_name' => ($r->user_name ?? '') ?: ('User #' . ($r->user_id ?? 0)),
                    'user_phone' => (string) ($r->user_phone ?? ''),
                    'target' => (string) ($r->number ?? '-'),
                    'sub_target' => null,
                    'amount' => (float) ($r->amount ?? 0),
                    'extra_amount' => (float) ($r->charge ?? 0),
                    'total_amount' => (float) ($r->total_amount ?? $r->amount ?? 0),
                    'status' => (string) ($r->status ?? 'pending'),
                    'meta' => 'PIN verified',
                    'created_at' => $r->created_at ?? null,
                ]);
            }
        }

        $counts['all'] = $items->count();

        if ($category !== 'all') {
            $items = $items->where('category', $category);
        }

        if ($search !== '') {
            $s = mb_strtolower($search, 'UTF-8');
            $items = $items->filter(static function (array $row) use ($s): bool {
                return str_contains(mb_strtolower((string) $row['ref_code'], 'UTF-8'), $s)
                    || str_contains(mb_strtolower((string) $row['user_name'], 'UTF-8'), $s)
                    || str_contains(mb_strtolower((string) $row['user_phone'], 'UTF-8'), $s)
                    || str_contains(mb_strtolower((string) $row['target'], 'UTF-8'), $s)
                    || str_contains(mb_strtolower((string) $row['service_label'], 'UTF-8'), $s);
            });
        }

        $items = $items
            ->sortByDesc(static fn (array $row): int => strtotime((string) ($row['created_at'] ?? now())) ?: 0)
            ->values();

        $totalPendingAmount = round((float) $items->sum('total_amount'), 2);

        $personalNumbers = $this->hasTable('personal_numbers')
            ? DB::table('personal_numbers')
                ->when($this->hasColumn('personal_numbers', 'is_active'), fn ($q) => $q->where('is_active', 1))
                ->when($this->hasColumn('personal_numbers', 'priority'), fn ($q) => $q->orderBy('priority'))
                ->get()
            : collect();

        return view('admin.pending.requests', [
            'items' => $items,
            'counts' => $counts,
            'category' => $category,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'personalNumbers' => $personalNumbers,
            'totalPendingAmount' => $totalPendingAmount,
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'in:' . implode(',', array_diff(self::ALLOWED_CATEGORIES, ['all']))],
            'id' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $category = strtolower(trim((string) $validated['category']));
        $id = (int) $validated['id'];
        $ref = trim((string) ($validated['reference'] ?? ''));
        $note = trim((string) ($validated['note'] ?? ''));

        $pushPayload = $this->approveSingleItem($category, $id, $ref, $note);

        if (!$pushPayload) {
            return back()->with('error', 'রিকোয়েস্ট Approve করা যায়নি বা এটি ইতিমধ্যে প্রসেসড হয়েছে।');
        }

        $sentCount = $this->sendTargetedPushOnly(
            $pushPayload['user_id'],
            $pushPayload['title'],
            $pushPayload['body'],
            $pushPayload['data']
        );

        $msg = $sentCount > 0
            ? 'রিকোয়েস্ট সফলভাবে Approve করা হয়েছে এবং শুধুমাত্র সংশ্লিষ্ট ইউজারের ডিভাইসে পুশ নোটিফিকেশন পাঠানো হয়েছে।'
            : 'রিকোয়েস্ট সফলভাবে Approve করা হয়েছে। (ইউজারের অ্যাক্টিভ FCM টোকেন না থাকায় পুশ যায়নি।)';

        return back()->with('success', $msg);
    }

    public function reject(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'in:' . implode(',', array_diff(self::ALLOWED_CATEGORIES, ['all']))],
            'id' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
            'refund' => ['nullable', 'boolean'],
        ]);

        $category = strtolower(trim((string) $validated['category']));
        $id = (int) $validated['id'];
        $reason = trim((string) ($validated['reason'] ?? 'Rejected by admin'));
        if ($reason === '') {
            $reason = 'Rejected by admin';
        }
        $shouldRefund = (bool) $request->boolean('refund', true);

        $pushPayload = $this->rejectSingleItem($category, $id, $reason, $shouldRefund);

        if (!$pushPayload) {
            return back()->with('error', 'রিকোয়েস্ট Reject করা যায়নি বা এটি ইতিমধ্যে প্রসেসড হয়েছে।');
        }

        $sentCount = $this->sendTargetedPushOnly(
            $pushPayload['user_id'],
            $pushPayload['title'],
            $pushPayload['body'],
            $pushPayload['data']
        );

        $msg = $sentCount > 0
            ? 'রিকোয়েস্ট বাতিল করা হয়েছে, প্রযোজ্য ব্যালেন্স রিফান্ড ও শুধুমাত্র সংশ্লিষ্ট ইউজারকে পুশ নোটিফিকেশন পাঠানো হয়েছে।'
            : 'রিকোয়েস্ট বাতিল ও প্রযোজ্য ব্যালেন্স রিফান্ড সম্পন্ন হয়েছে। (ইউজারের অ্যাক্টিভ FCM টোকেন না থাকায় পুশ যায়নি।)';

        return back()->with('success', $msg);
    }

    public function bulkAction(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:approve,reject,delete'],
            'selected' => ['required', 'array', 'min:1', 'max:100'],
            'selected.*' => ['required', 'string', 'max:64'],
            'reason' => ['nullable', 'string', 'max:255'],
            'refund' => ['nullable', 'boolean'],
        ]);

        $action = strtolower((string) $validated['action']);
        $reason = trim((string) ($validated['reason'] ?? 'Cancelled in bulk by admin'));
        if ($reason === '') {
            $reason = 'Cancelled in bulk by admin';
        }
        $shouldRefund = (bool) $request->boolean('refund', true);

        $processed = 0;
        $pushes = [];

        foreach ($validated['selected'] as $key) {
            [$category, $id] = $this->parseSelectionKey((string) $key);
            if (!$category || $id <= 0) {
                continue;
            }

            if ($action === 'approve') {
                $push = $this->approveSingleItem($category, $id, '', 'Bulk approved');
                if ($push) {
                    $processed++;
                    $pushes[] = $push;
                }
            } elseif ($action === 'reject') {
                $push = $this->rejectSingleItem($category, $id, $reason, $shouldRefund);
                if ($push) {
                    $processed++;
                    $pushes[] = $push;
                }
            } elseif ($action === 'delete') {
                if ($this->deleteSingleItem($category, $id)) {
                    $processed++;
                }
            }
        }

        // Dispatch live FCM pushes strictly after all transactions commit (no DB storage).
        $pushSent = 0;
        foreach ($pushes as $p) {
            if ($this->sendTargetedPushOnly($p['user_id'], $p['title'], $p['body'], $p['data']) > 0) {
                $pushSent++;
            }
        }

        $suffix = $action === 'delete' ? '' : " ({$pushSent} জন ইউজারকে লাইভ পুশ পাঠানো হয়েছে।)";
        return back()->with('success', $processed . 'টি রিকোয়েস্টের উপর ' . strtoupper($action) . ' অ্যাকশন সম্পন্ন হয়েছে।' . $suffix);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'in:' . implode(',', array_diff(self::ALLOWED_CATEGORIES, ['all']))],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $deleted = $this->deleteSingleItem(
            strtolower(trim((string) $validated['category'])),
            (int) $validated['id']
        );

        return $deleted
            ? back()->with('success', 'রিকোয়েস্ট সফলভাবে ডিলিট করা হয়েছে।')
            : back()->with('error', 'রিকোয়েস্ট ডিলিট করা যায়নি।');
    }

    private function approveSingleItem(string $category, int $id, string $ref = '', string $note = ''): ?array
    {
        $pushPayload = null;

        try {
            DB::transaction(function () use ($category, $id, $ref, $note, &$pushPayload): void {
                $adminId = Auth::id();

                if ($category === 'recharge' && $this->hasTable('modem_recharge_queue')) {
                    $row = DB::table('modem_recharge_queue')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || in_array($status, ['success', 'completed', 'failed', 'cancelled', 'rejected'], true)) {
                        return;
                    }

                    $trx = $ref !== '' ? $ref : (($row->provider_trx ?? '') ?: 'ADMIN-OK-' . Str::upper(Str::random(6)));
                    $update = $this->filterExistingColumns('modem_recharge_queue', [
                        'status' => 'success',
                        'provider_trx' => $trx,
                        'admin_id' => $adminId,
                        'admin_note' => $note !== '' ? $note : null,
                        'completed_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if (DB::table('modem_recharge_queue')->where('id', $id)->update($update) !== 1) {
                        return;
                    }

                    $pushPayload = [
                        'user_id' => (int) ($row->user_id ?? 0),
                        'title' => 'মোবাইল রিচার্জ সফল হয়েছে',
                        'body' => sprintf(
                            '%s (%s) নম্বরে ৳%s রিচার্জ সফলভাবে সম্পন্ন হয়েছে। Trx: %s',
                            (string) ($row->phone ?? ''),
                            strtoupper((string) ($row->operator ?? '')),
                            number_format((float) ($row->amount ?? 0), 2),
                            $trx
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => 'recharge',
                            'request_id' => (string) $id,
                            'status' => 'success',
                            'amount' => (string) round((float) ($row->amount ?? 0), 2),
                            'refunded' => '0',
                            'url' => url('/user/history'),
                        ],
                    ];
                } elseif (in_array($category, self::OFFER_CATEGORIES, true) && $this->hasTable('offer_orders')) {
                    $row = DB::table('offer_orders')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || !in_array($status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $update = $this->filterExistingColumns('offer_orders', [
                        'status' => 'completed',
                        'reference_id' => $ref !== '' ? $ref : ($row->reference_id ?? null),
                        'admin_note' => $note !== '' ? $note : ($row->admin_note ?? null),
                        'admin_id' => $adminId,
                        'completed_at' => now(),
                        'processed_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if (DB::table('offer_orders')->where('id', $id)->update($update) !== 1) {
                        return;
                    }

                    $label = $this->categoryLabel($category);
                    $pushPayload = [
                        'user_id' => (int) ($row->user_id ?? 0),
                        'title' => $label . ' সফল হয়েছে',
                        'body' => sprintf(
                            '%s নম্বরে "%s" (৳%s) সফলভাবে সম্পন্ন হয়েছে।%s',
                            (string) ($row->phone ?? ''),
                            (string) ($row->package_name ?? 'Offer Pack'),
                            number_format((float) ($row->amount ?? 0), 2),
                            $ref !== '' ? " Ref: {$ref}" : ''
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => $category,
                            'request_id' => (string) $id,
                            'status' => 'completed',
                            'amount' => (string) round((float) ($row->amount ?? 0), 2),
                            'refunded' => '0',
                            'url' => url('/user/history'),
                        ],
                    ];
                } elseif ($category === 'add_money' && $this->hasTable('add_money_requests')) {
                    $row = DB::table('add_money_requests')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || !in_array($status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $amt = (float) ($row->amount ?? 0);
                    $bonus = (float) ($row->bonus_amount ?? 0);
                    $credit = round((float) (($row->total_credit ?? 0) > 0 ? $row->total_credit : ($amt + $bonus)), 2);
                    $userId = (int) ($row->user_id ?? 0);
                    $walletType = strtolower(trim((string) ($row->wallet_type ?? 'main')));
                    $walletCol = ($walletType === 'drive' && $this->hasColumn('users', 'drive_balance')) ? 'drive_balance' : 'balance';

                    if ($credit > 0 && $userId > 0 && $this->hasTable('users') && $this->hasColumn('users', $walletCol)) {
                        $userRow = DB::table('users')->where('id', $userId)->lockForUpdate()->first([$walletCol]);
                        $before = (float) ($userRow->{$walletCol} ?? 0);
                        $after = round($before + $credit, 2);

                        DB::table('users')->where('id', $userId)->update([$walletCol => $after]);

                        $this->logWalletTransactionSafe(
                            $userId,
                            $credit,
                            $before,
                            $after,
                            'credit',
                            $walletCol === 'drive_balance' ? 'drive' : 'main',
                            "Add Money Approved #{$id} (" . strtoupper((string) ($row->provider ?? 'MFS')) . ')',
                            $id,
                            $ref !== '' ? $ref : (string) ($row->trx_id ?? '')
                        );
                    }

                    $update = $this->filterExistingColumns('add_money_requests', [
                        'status' => 'completed',
                        'trx_id' => $ref !== '' ? $ref : ($row->trx_id ?? null),
                        'admin_note' => $note !== '' ? $note : ($row->admin_note ?? null),
                        'admin_id' => $adminId,
                        'credited_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if (DB::table('add_money_requests')->where('id', $id)->update($update) !== 1) {
                        return;
                    }

                    $walletLabel = $walletCol === 'drive_balance' ? 'ড্রাইভ ওয়ালেট' : 'মেইন ব্যালেন্স';
                    $pushPayload = [
                        'user_id' => $userId,
                        'title' => 'অ্যাড মানি সফল হয়েছে',
                        'body' => sprintf(
                            'আপনার %s-এ ৳%s যুক্ত হয়েছে (%s)।',
                            $walletLabel,
                            number_format($credit, 2),
                            strtoupper((string) ($row->provider ?? 'MFS'))
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => 'add_money',
                            'request_id' => (string) $id,
                            'status' => 'completed',
                            'amount' => (string) $credit,
                            'refunded' => '0',
                            'url' => url('/user/add-money'),
                        ],
                    ];
                } elseif ($category === 'registration' && $this->hasTable('registration_requests')) {
                    $reg = DB::table('registration_requests')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($reg->status ?? '')));
                    if (!$reg || $status === 'approved') {
                        return;
                    }

                    $createdUserId = null;
                    if ($this->hasTable('users')) {
                        $emailVal = $this->firstNonEmpty($reg, ['email'], '');
                        $phoneVal = $this->firstNonEmpty($reg, ['phone', 'mobile', 'contact_number'], '');

                        $existingQuery = DB::table('users');
                        $hasWhere = false;
                        if ($emailVal !== '' && $this->hasColumn('users', 'email')) {
                            $existingQuery->where('email', $emailVal);
                            $hasWhere = true;
                        }
                        if ($phoneVal !== '' && $this->hasColumn('users', 'phone')) {
                            $hasWhere ? $existingQuery->orWhere('phone', $phoneVal) : $existingQuery->where('phone', $phoneVal);
                            $hasWhere = true;
                        }

                        $existing = $hasWhere ? $existingQuery->first() : null;
                        if (!$existing) {
                            $nameVal = $this->firstNonEmpty($reg, ['name', 'full_name', 'applicant_name', 'display_name'], 'User #' . $reg->id);
                            $passwordVal = $this->firstNonEmpty($reg, ['password_hash', 'password'], '');

                            $userData = $this->filterExistingColumns('users', [
                                'name' => $nameVal,
                                'email' => $emailVal !== '' ? $emailVal : null,
                                'phone' => $phoneVal !== '' ? $phoneVal : null,
                                'username' => $reg->username ?? null,
                                'pin_hash' => $reg->pin_hash ?? null,
                                'reseller_level_id' => $reg->reseller_level_id ?? null,
                                'password' => $passwordVal !== '' ? $passwordVal : Hash::make(Str::random(16)),
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                            $createdUserId = (int) DB::table('users')->insertGetId($userData);
                        } else {
                            $createdUserId = (int) $existing->id;
                        }
                    }

                    $update = $this->filterExistingColumns('registration_requests', [
                        'status' => 'approved',
                        'is_paid' => 1,
                        'payment_ref' => $ref !== '' ? $ref : ($reg->payment_ref ?? null),
                        'created_user_id' => $createdUserId,
                        'updated_at' => now(),
                    ]);

                    DB::table('registration_requests')->where('id', $id)->update($update);

                    if ($createdUserId && $createdUserId > 0) {
                        $pushPayload = [
                            'user_id' => $createdUserId,
                            'title' => 'অ্যাকাউন্ট অনুমোদিত হয়েছে',
                            'body' => 'আপনার রেজিস্ট্রেশন রিকোয়েস্ট সফলভাবে অনুমোদিত হয়েছে। এখন লগইন করে সেবা ব্যবহার করতে পারবেন।',
                            'data' => [
                                'type' => 'registration_approved',
                                'category' => 'registration',
                                'request_id' => (string) $id,
                                'status' => 'approved',
                                'url' => url('/user/dashboard'),
                            ],
                        ];
                    }
                } elseif ($category === 'mfs' && $this->hasTable('mobile_banking_requests')) {
                    $row = DB::table('mobile_banking_requests')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || !in_array($status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $update = $this->filterExistingColumns('mobile_banking_requests', [
                        'status' => 'approved',
                        'admin_id' => $adminId,
                        'admin_note' => $note !== '' ? $note : null,
                        'updated_at' => now(),
                    ]);

                    if (DB::table('mobile_banking_requests')->where('id', $id)->update($update) !== 1) {
                        return;
                    }

                    $pushPayload = [
                        'user_id' => (int) ($row->user_id ?? 0),
                        'title' => 'মোবাইল ব্যাংকিং সফল হয়েছে',
                        'body' => sprintf(
                            '%s (%s) নম্বরে ৳%s রিকোয়েস্ট সফলভাবে সম্পন্ন হয়েছে।',
                            (string) ($row->number ?? ''),
                            strtoupper((string) ($row->service ?? 'MFS')),
                            number_format((float) ($row->amount ?? 0), 2)
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => 'mfs',
                            'request_id' => (string) $id,
                            'status' => 'approved',
                            'amount' => (string) round((float) ($row->amount ?? 0), 2),
                            'refunded' => '0',
                            'url' => url('/user/history'),
                        ],
                    ];
                }
            }, 3);
        } catch (Throwable $e) {
            Log::error('PendingRequest approve failed.', [
                'category' => $category,
                'id' => $id,
                'message' => $e->getMessage(),
            ]);
            return null;
        }

        return ($pushPayload && ($pushPayload['user_id'] ?? 0) > 0) ? $pushPayload : null;
    }

    private function rejectSingleItem(string $category, int $id, string $reason = 'Rejected by admin', bool $shouldRefund = true): ?array
    {
        $pushPayload = null;

        try {
            DB::transaction(function () use ($category, $id, $reason, $shouldRefund, &$pushPayload): void {
                $adminId = Auth::id();

                if ($category === 'recharge' && $this->hasTable('modem_recharge_queue')) {
                    $row = DB::table('modem_recharge_queue')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || in_array($status, ['success', 'completed', 'failed', 'cancelled', 'rejected'], true)) {
                        return;
                    }

                    $userId = (int) ($row->user_id ?? 0);
                    $refundAmt = round((float) ($row->amount ?? 0), 2);
                    $refunded = $shouldRefund && $this->refundUserWalletLocked(
                        $userId,
                        'balance',
                        $refundAmt,
                        "Recharge Refund #{$id} ({$reason})",
                        $id
                    );

                    $update = $this->filterExistingColumns('modem_recharge_queue', [
                        'status' => 'failed',
                        'failure_reason' => $reason,
                        'admin_id' => $adminId,
                        'completed_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if (DB::table('modem_recharge_queue')->where('id', $id)->update($update) !== 1) {
                        return;
                    }

                    $pushPayload = [
                        'user_id' => $userId,
                        'title' => $refunded ? 'মোবাইল রিচার্জ বাতিল ও রিফান্ড' : 'মোবাইল রিচার্জ বাতিল হয়েছে',
                        'body' => $refunded
                            ? sprintf('%s নম্বরের ৳%s রিচার্জ বাতিল হয়েছে। ৳%s ব্যালেন্স রিটার্ন করা হয়েছে। কারণ: %s', (string) ($row->phone ?? ''), number_format($refundAmt, 2), number_format($refundAmt, 2), $reason)
                            : sprintf('%s নম্বরের ৳%s রিচার্জ বাতিল হয়েছে। কারণ: %s', (string) ($row->phone ?? ''), number_format($refundAmt, 2), $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => 'recharge',
                            'request_id' => (string) $id,
                            'status' => 'failed',
                            'amount' => (string) $refundAmt,
                            'refunded' => $refunded ? '1' : '0',
                            'url' => url('/user/history'),
                        ],
                    ];
                } elseif (in_array($category, self::OFFER_CATEGORIES, true) && $this->hasTable('offer_orders')) {
                    $row = DB::table('offer_orders')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || !in_array($status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $userId = (int) ($row->user_id ?? 0);
                    $refundAmt = round((float) ($row->amount ?? 0), 2);
                    $walletType = strtolower(trim((string) ($row->wallet_type ?? 'main')));
                    $walletCol = ($walletType === 'drive' && $this->hasColumn('users', 'drive_balance'))
                        ? 'drive_balance'
                        : 'balance';
                    $walletLabel = $walletCol === 'drive_balance' ? 'ড্রাইভ ওয়ালেট' : 'মেইন ব্যালেন্স';

                    $refunded = $shouldRefund && $this->refundUserWalletLocked(
                        $userId,
                        $walletCol,
                        $refundAmt,
                        $this->categoryLabel($category) . " Refund #{$id} ({$reason})",
                        $id
                    );

                    $update = $this->filterExistingColumns('offer_orders', [
                        'status' => 'failed',
                        'admin_reason' => $reason,
                        'failure_reason' => $reason,
                        'admin_note' => $reason,
                        'admin_id' => $adminId,
                        'processed_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if (DB::table('offer_orders')->where('id', $id)->update($update) !== 1) {
                        return;
                    }

                    $label = $this->categoryLabel($category);
                    $pushPayload = [
                        'user_id' => $userId,
                        'title' => $refunded ? ($label . ' বাতিল ও রিফান্ড') : ($label . ' বাতিল হয়েছে'),
                        'body' => $refunded
                            ? sprintf('"%s" (৳%s) অর্ডার বাতিল হয়েছে। %s-এ ৳%s রিটার্ন করা হয়েছে। কারণ: %s', (string) ($row->package_name ?? 'Offer'), number_format($refundAmt, 2), $walletLabel, number_format($refundAmt, 2), $reason)
                            : sprintf('"%s" (৳%s) অর্ডার বাতিল হয়েছে। কারণ: %s', (string) ($row->package_name ?? 'Offer'), number_format($refundAmt, 2), $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => $category,
                            'request_id' => (string) $id,
                            'status' => 'failed',
                            'amount' => (string) $refundAmt,
                            'refunded' => $refunded ? '1' : '0',
                            'url' => url('/user/history'),
                        ],
                    ];
                } elseif ($category === 'add_money' && $this->hasTable('add_money_requests')) {
                    $row = DB::table('add_money_requests')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || !in_array($status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $update = $this->filterExistingColumns('add_money_requests', [
                        'status' => 'cancelled',
                        'admin_note' => $reason,
                        'admin_id' => $adminId,
                        'updated_at' => now(),
                    ]);

                    if (DB::table('add_money_requests')->where('id', $id)->update($update) !== 1) {
                        return;
                    }

                    $pushPayload = [
                        'user_id' => (int) ($row->user_id ?? 0),
                        'title' => 'অ্যাড মানি বাতিল হয়েছে',
                        'body' => sprintf('আপনার ৳%s অ্যাড মানি রিকোয়েস্ট বাতিল করা হয়েছে। কারণ: %s', number_format((float) ($row->amount ?? 0), 2), $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => 'add_money',
                            'request_id' => (string) $id,
                            'status' => 'cancelled',
                            'amount' => (string) round((float) ($row->amount ?? 0), 2),
                            'refunded' => '0',
                            'url' => url('/user/add-money'),
                        ],
                    ];
                } elseif ($category === 'registration' && $this->hasTable('registration_requests')) {
                    $reg = DB::table('registration_requests')->where('id', $id)->lockForUpdate()->first();
                    if (!$reg) {
                        return;
                    }

                    DB::table('registration_requests')->where('id', $id)->update(
                        $this->filterExistingColumns('registration_requests', [
                            'status' => 'rejected',
                            'admin_note' => $reason,
                            'updated_at' => now(),
                        ])
                    );

                    if (!empty($reg->created_user_id)) {
                        $pushPayload = [
                            'user_id' => (int) $reg->created_user_id,
                            'title' => 'রেজিস্ট্রেশন বাতিল হয়েছে',
                            'body' => 'আপনার রেজিস্ট্রেশন রিকোয়েস্ট বাতিল করা হয়েছে। কারণ: ' . $reason,
                            'data' => [
                                'type' => 'registration_rejected',
                                'category' => 'registration',
                                'request_id' => (string) $id,
                                'status' => 'rejected',
                                'url' => url('/user/dashboard'),
                            ],
                        ];
                    }
                } elseif ($category === 'mfs' && $this->hasTable('mobile_banking_requests')) {
                    $row = DB::table('mobile_banking_requests')->where('id', $id)->lockForUpdate()->first();
                    $status = strtolower(trim((string) ($row->status ?? '')));
                    if (!$row || !in_array($status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $userId = (int) ($row->user_id ?? 0);
                    $refundAmt = round((float) ($row->total_amount ?? $row->amount ?? 0), 2);
                    $refunded = $shouldRefund && $this->refundUserWalletLocked(
                        $userId,
                        'balance',
                        $refundAmt,
                        "MFS Refund #{$id} ({$reason})",
                        $id
                    );

                    DB::table('mobile_banking_requests')->where('id', $id)->update(
                        $this->filterExistingColumns('mobile_banking_requests', [
                            'status' => 'rejected',
                            'admin_id' => $adminId,
                            'updated_at' => now(),
                        ])
                    );

                    $pushPayload = [
                        'user_id' => $userId,
                        'title' => $refunded ? 'মোবাইল ব্যাংকিং বাতিল ও রিফান্ড' : 'মোবাইল ব্যাংকিং বাতিল হয়েছে',
                        'body' => $refunded
                            ? sprintf('%s নম্বরের রিকোয়েস্ট বাতিল হয়েছে। ৳%s ব্যালেন্স রিটার্ন করা হয়েছে। কারণ: %s', (string) ($row->number ?? ''), number_format($refundAmt, 2), $reason)
                            : sprintf('%s নম্বরের রিকোয়েস্ট বাতিল হয়েছে। কারণ: %s', (string) ($row->number ?? ''), $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => 'mfs',
                            'request_id' => (string) $id,
                            'status' => 'rejected',
                            'amount' => (string) $refundAmt,
                            'refunded' => $refunded ? '1' : '0',
                            'url' => url('/user/history'),
                        ],
                    ];
                }
            }, 3);
        } catch (Throwable $e) {
            Log::error('PendingRequest reject failed.', [
                'category' => $category,
                'id' => $id,
                'message' => $e->getMessage(),
            ]);
            return null;
        }

        return ($pushPayload && ($pushPayload['user_id'] ?? 0) > 0) ? $pushPayload : null;
    }

    private function refundUserWalletLocked(int $userId, string $walletCol, float $amount, string $description, int $refId): bool
    {
        if ($userId <= 0 || $amount <= 0 || !$this->hasTable('users') || !$this->hasColumn('users', $walletCol)) {
            return false;
        }

        $userRow = DB::table('users')->where('id', $userId)->lockForUpdate()->first([$walletCol]);
        if (!$userRow) {
            return false;
        }

        $before = (float) ($userRow->{$walletCol} ?? 0);
        $after = round($before + $amount, 2);

        if (DB::table('users')->where('id', $userId)->update([$walletCol => $after]) !== 1) {
            return false;
        }

        $this->logWalletTransactionSafe(
            $userId,
            $amount,
            $before,
            $after,
            'credit',
            $walletCol === 'drive_balance' ? 'drive' : 'main',
            $description,
            $refId,
            'REFUND-' . $refId
        );

        return true;
    }

    private function logWalletTransactionSafe(
        int $userId,
        float $amount,
        float $before,
        float $after,
        string $type,
        string $walletType,
        string $description,
        int $refId,
        string $trxId = ''
    ): void {
        if (!$this->hasTable('wallet_transactions')) {
            return;
        }

        try {
            $row = $this->filterExistingColumns('wallet_transactions', [
                'user_id' => $userId,
                'amount' => $amount,
                'balance_before' => $before,
                'before_balance' => $before,
                'balance_after' => $after,
                'after_balance' => $after,
                'type' => $type,
                'transaction_type' => $type,
                'direction' => $type,
                'wallet_type' => $walletType,
                'balance_type' => $walletType,
                'description' => $description,
                'details' => $description,
                'note' => $description,
                'reference_id' => $refId,
                'order_id' => $refId,
                'trx_id' => $trxId !== '' ? $trxId : null,
                'reference' => $trxId !== '' ? $trxId : null,
                'status' => 'completed',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (isset($row['user_id'], $row['amount'])) {
                DB::table('wallet_transactions')->insert($row);
            }
        } catch (Throwable $e) {
            Log::warning('wallet_transactions log skipped.', ['user_id' => $userId, 'message' => $e->getMessage()]);
        }
    }

    private function deleteSingleItem(string $category, int $id): bool
    {
        try {
            return DB::transaction(function () use ($category, $id): bool {
                $table = match ($category) {
                    'recharge' => 'modem_recharge_queue',
                    'drive', 'regular', 'internet', 'voice', 'sms', 'bill' => 'offer_orders',
                    'add_money' => 'add_money_requests',
                    'registration' => 'registration_requests',
                    'mfs' => 'mobile_banking_requests',
                    default => null,
                };

                if (!$table || !$this->hasTable($table)) {
                    return false;
                }

                return DB::table($table)->where('id', $id)->delete() > 0;
            });
        } catch (Throwable $e) {
            Log::error('PendingRequest delete failed.', ['category' => $category, 'id' => $id, 'message' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Send live FCM HTTP v1 push notification strictly to the specific user's active device tokens.
     * IMPORTANT: Does NOT insert or save any notification row in any database table.
     */
    private function sendTargetedPushOnly(int $userId, string $title, string $body, array $data = []): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $tokens = $this->collectUserFcmTokens($userId);
        if (empty($tokens)) {
            return 0;
        }

        [$projectId, $credentialsPath] = $this->resolveFcmV1Config();
        if ($projectId === '' || $credentialsPath === '' || !is_file($credentialsPath)) {
            Log::warning('FCM HTTP v1 credentials not configured; skipped live push.', [
                'user_id' => $userId,
                'has_project_id' => $projectId !== '',
                'has_credentials_file' => $credentialsPath !== '' && is_file($credentialsPath),
            ]);
            return 0;
        }

        $accessToken = $this->getFcmV1AccessToken($credentialsPath);
        if (!$accessToken) {
            return 0;
        }

        $payloadData = array_map(
            static fn ($v): string => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE),
            array_merge($data, [
                'user_id' => (string) $userId,
                'title' => $title,
                'body' => $body,
            ])
        );

        $sentCount = 0;
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        foreach ($tokens as $token) {
            try {
                $response = Http::timeout(8)
                    ->connectTimeout(4)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->post($endpoint, [
                        'message' => [
                            'token' => $token,
                            'notification' => [
                                'title' => $title,
                                'body' => $body,
                            ],
                            'data' => $payloadData,
                            'android' => [
                                'priority' => 'HIGH',
                                'notification' => [
                                    'sound' => 'default',
                                    'channel_id' => 'mubk_alerts',
                                ],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $sentCount++;
                } else {
                    Log::warning('FCM v1 push rejected.', [
                        'user_id' => $userId,
                        'status' => $response->status(),
                    ]);
                }
            } catch (Throwable $e) {
                Log::warning('FCM v1 push request failed.', [
                    'user_id' => $userId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $sentCount;
    }

    /** @return array{0: string, 1: string} */
    private function resolveFcmV1Config(): array
    {
        $projectId = trim((string) (
            config('services.fcm.project_id')
            ?: config('services.firebase.project_id')
            ?: env('FCM_PROJECT_ID')
            ?: env('FIREBASE_PROJECT_ID', '')
        ));

        $candidates = array_filter([
            trim((string) (config('services.fcm.credentials') ?: '')),
            trim((string) (config('services.firebase.credentials') ?: '')),
            trim((string) env('FCM_CREDENTIALS_PATH', '')),
            trim((string) env('FIREBASE_CREDENTIALS', '')),
            trim((string) env('GOOGLE_APPLICATION_CREDENTIALS', '')),
            storage_path('app/firebase-credentials.json'),
            storage_path('app/firebase/firebase_credentials.json'),
            storage_path('app/firebase/service-account.json'),
        ]);

        $credentialsPath = '';
        foreach ($candidates as $path) {
            if (is_file($path)) {
                $credentialsPath = $path;
                break;
            }
        }

        if ($projectId === '' && $credentialsPath !== '') {
            $json = json_decode((string) @file_get_contents($credentialsPath), true);
            if (is_array($json) && !empty($json['project_id'])) {
                $projectId = trim((string) $json['project_id']);
            }
        }

        return [$projectId, $credentialsPath];
    }

    private function getFcmV1AccessToken(string $credentialsPath): ?string
    {
        return Cache::remember('fcm_v1_token_' . md5($credentialsPath), 3000, function () use ($credentialsPath): ?string {
            try {
                $json = json_decode((string) file_get_contents($credentialsPath), true);
                if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
                    return null;
                }

                $tokenUri = (string) ($json['token_uri'] ?? 'https://oauth2.googleapis.com/token');
                $now = time();
                $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
                $claim = $this->base64UrlEncode((string) json_encode([
                    'iss' => $json['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => $tokenUri,
                    'iat' => $now,
                    'exp' => $now + 3600,
                ]));

                $signature = '';
                $key = openssl_pkey_get_private($json['private_key']);
                if (!$key || !openssl_sign($header . '.' . $claim, $signature, $key, OPENSSL_ALGO_SHA256)) {
                    return null;
                }

                $jwt = $header . '.' . $claim . '.' . $this->base64UrlEncode($signature);
                $res = Http::timeout(8)->asForm()->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

                return $res->successful() ? ($res->json('access_token') ?: null) : null;
            } catch (Throwable $e) {
                Log::warning('FCM v1 access token generation failed.', ['message' => $e->getMessage()]);
                return null;
            }
        });
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** @return array<int, string> */
    private function collectUserFcmTokens(int $userId): array
    {
        $tokens = [];

        try {
            foreach (['user_fcm_tokens', 'device_tokens', 'fcm_tokens'] as $tbl) {
                if (!$this->hasTable($tbl)) {
                    continue;
                }
                $cols = $this->getColumns($tbl);
                $tokenCol = collect(['token', 'fcm_token', 'device_token'])->first(
                    static fn (string $c): bool => in_array($c, $cols, true)
                );
                if (!$tokenCol || !in_array('user_id', $cols, true)) {
                    continue;
                }

                $query = DB::table($tbl)->where('user_id', $userId);
                if (in_array('is_active', $cols, true)) {
                    $query->where('is_active', 1);
                }

                foreach ($query->pluck($tokenCol) as $t) {
                    $val = trim((string) $t);
                    if ($val !== '') {
                        $tokens[] = $val;
                    }
                }
            }

            if ($this->hasTable('users')) {
                $cols = $this->getColumns('users');
                $userTokenCols = array_values(array_intersect(['fcm_token', 'device_token'], $cols));
                if (!empty($userTokenCols)) {
                    $user = DB::table('users')->where('id', $userId)->first($userTokenCols);
                    if ($user) {
                        foreach ($userTokenCols as $col) {
                            $val = trim((string) ($user->{$col} ?? ''));
                            if ($val !== '') {
                                $tokens[] = $val;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Error collecting user FCM tokens.', ['user_id' => $userId, 'message' => $e->getMessage()]);
        }

        return array_values(array_unique($tokens));
    }

    private function hasTable(string $table): bool
    {
        if (!array_key_exists($table, $this->tableExistsCache)) {
            $this->tableExistsCache[$table] = Schema::hasTable($table);
        }
        return $this->tableExistsCache[$table];
    }

    /** @return array<int, string> */
    private function getColumns(string $table): array
    {
        if (!isset($this->tableColumnsCache[$table])) {
            $this->tableColumnsCache[$table] = $this->hasTable($table) ? Schema::getColumnListing($table) : [];
        }
        return $this->tableColumnsCache[$table];
    }

    private function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->getColumns($table), true);
    }

    /** @return array<int, string> */
    private function existingSelects(string $table, string $alias, array $columns, array $extra = []): array
    {
        $existing = $this->getColumns($table);
        $selects = [];
        foreach ($columns as $col) {
            if (in_array($col, $existing, true)) {
                $selects[] = "{$alias}.{$col}";
            }
        }
        return array_merge($selects, $extra);
    }

    /** @return array<string, mixed> */
    private function filterExistingColumns(string $table, array $values): array
    {
        $existing = $this->getColumns($table);
        $filtered = [];
        foreach ($values as $col => $val) {
            if (in_array($col, $existing, true)) {
                $filtered[$col] = $val;
            }
        }
        return $filtered;
    }

    private function firstNonEmpty(object $row, array $candidates, string $default = ''): string
    {
        foreach ($candidates as $field) {
            if (isset($row->{$field}) && trim((string) $row->{$field}) !== '') {
                return trim((string) $row->{$field});
            }
        }
        return $default;
    }

    private function applyStatusFilter($query, string $column, string $statusFilter, array $allPendingStatuses, string $approvalStatus): void
    {
        if ($statusFilter === 'all_pending') {
            $query->whereIn($column, $allPendingStatuses);
        } elseif ($statusFilter === 'pending_approval') {
            $query->where($column, $approvalStatus);
        } else {
            $query->where($column, $statusFilter);
        }
    }

    private function categoryLabel(string $category): string
    {
        return match ($category) {
            'recharge' => 'মোবাইল রিচার্জ',
            'drive' => 'ড্রাইভ প্যাক',
            'regular' => 'রেগুলার প্যাক',
            'internet' => 'ইন্টারনেট প্যাক',
            'voice' => 'ভয়েস/মিনিট প্যাক',
            'sms' => 'এসএমএস প্যাক',
            'bill' => 'বিল পেমেন্ট',
            'mfs' => 'মোবাইল ব্যাংকিং',
            'add_money' => 'অ্যাড মানি',
            'registration' => 'রেজিস্ট্রেশন',
            default => 'রিকোয়েস্ট',
        };
    }

    /** @return array{0: ?string, 1: int} */
    private function parseSelectionKey(string $key): array
    {
        $key = trim($key);
        foreach (['add_money', 'recharge', 'drive', 'regular', 'internet', 'voice', 'sms', 'bill', 'registration', 'mfs'] as $prefix) {
            $needle = $prefix . '_';
            if (str_starts_with($key, $needle)) {
                return [$prefix, (int) substr($key, strlen($needle))];
            }
        }
        return [null, 0];
    }
}