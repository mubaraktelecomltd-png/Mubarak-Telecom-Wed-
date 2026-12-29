<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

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
                ->select([
                    'mrq.id',
                    'mrq.user_id',
                    'mrq.trx_id',
                    'mrq.channel_type',
                    'mrq.channel_code',
                    'mrq.source_number',
                    'mrq.phone',
                    'mrq.operator',
                    'mrq.sim_type',
                    'mrq.amount',
                    'mrq.status',
                    'mrq.provider_trx',
                    'mrq.failure_reason',
                    'mrq.created_at',
                    'u.name as user_name',
                    'u.phone as user_phone',
                ]);

            $this->applyStatusFilter($q, 'mrq.status', $statusFilter, ['pending', 'dispatched'], 'pending');

            foreach ($q->orderByDesc('mrq.id')->limit(300)->get() as $r) {
                $counts['recharge']++;
                $items->push([
                    'key' => 'recharge_' . $r->id,
                    'source_table' => 'modem_recharge_queue',
                    'id' => (int) $r->id,
                    'category' => 'recharge',
                    'category_label' => $this->categoryLabel('recharge'),
                    'service_label' => strtoupper((string) ($r->operator ?: $r->channel_code ?: 'RECHARGE')),
                    'type_label' => strtoupper((string) ($r->sim_type ?: $r->channel_type ?: 'prepaid')),
                    'ref_code' => (string) ($r->trx_id ?: ('MRQ-' . $r->id)),
                    'user_id' => $r->user_id ? (int) $r->user_id : null,
                    'user_name' => $r->user_name ?: ('User #' . $r->user_id),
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
            $selects = [
                'oo.id',
                'oo.order_number',
                'oo.user_id',
                'oo.offer_type',
                'oo.operator_name',
                'oo.phone',
                'oo.package_name',
                'oo.amount',
                'oo.commission',
                'oo.wallet_type',
                'oo.status',
                'oo.reference_id',
                'oo.admin_reason',
                'oo.created_at',
                'u.name as user_name',
                'u.phone as user_phone',
            ];
            if ($hasOfferCategory) {
                $selects[] = 'oo.offer_category';
            }

            $q = DB::table('offer_orders as oo')
                ->leftJoin('users as u', 'u.id', '=', 'oo.user_id')
                ->select($selects);

            $this->applyStatusFilter($q, 'oo.status', $statusFilter, ['pending', 'processing'], 'pending');

            foreach ($q->orderByDesc('oo.id')->limit(300)->get() as $r) {
                $rawType = strtolower((string) ($hasOfferCategory && !empty($r->offer_category) ? $r->offer_category : ($r->offer_type ?? 'drive')));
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
                    'service_label' => strtoupper((string) ($r->operator_name ?: 'OFFER')),
                    'type_label' => strtoupper((string) ($r->wallet_type ?: 'main')),
                    'ref_code' => (string) ($r->order_number ?: ('ORD-' . $r->id)),
                    'user_id' => $r->user_id ? (int) $r->user_id : null,
                    'user_name' => $r->user_name ?: ('User #' . $r->user_id),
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
                ->select([
                    'am.id',
                    'am.user_id',
                    'am.mode',
                    'am.provider',
                    'am.wallet_type',
                    'am.sender_number',
                    'am.trx_id',
                    'am.amount',
                    'am.bonus_amount',
                    'am.total_credit',
                    'am.status',
                    'am.created_at',
                    'u.name as user_name',
                    'u.phone as user_phone',
                ]);

            $this->applyStatusFilter($q, 'am.status', $statusFilter, ['pending', 'processing'], 'pending');

            foreach ($q->orderByDesc('am.id')->limit(300)->get() as $r) {
                $counts['add_money']++;
                $items->push([
                    'key' => 'add_money_' . $r->id,
                    'source_table' => 'add_money_requests',
                    'id' => (int) $r->id,
                    'category' => 'add_money',
                    'category_label' => $this->categoryLabel('add_money'),
                    'service_label' => strtoupper((string) ($r->provider ?: 'ADD MONEY')),
                    'type_label' => strtoupper((string) ($r->wallet_type ?: 'main')),
                    'ref_code' => (string) ($r->trx_id ?: ('AM-' . $r->id)),
                    'user_id' => $r->user_id ? (int) $r->user_id : null,
                    'user_name' => $r->user_name ?: ('User #' . $r->user_id),
                    'user_phone' => (string) ($r->user_phone ?? ''),
                    'target' => (string) ($r->sender_number ?: '-'),
                    'sub_target' => 'Mode: ' . ($r->mode ?? 'personal_auto'),
                    'amount' => (float) ($r->amount ?? 0),
                    'extra_amount' => (float) ($r->bonus_amount ?? 0),
                    'total_amount' => (float) ($r->total_credit ?: ($r->amount ?? 0)),
                    'status' => (string) ($r->status ?? 'pending'),
                    'meta' => 'Wallet: ' . ($r->wallet_type ?? 'main'),
                    'created_at' => $r->created_at ?? null,
                ]);
            }
        }

        // 4. Registration Requests (registration_requests) - Schema-safe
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
                    'service_label' => strtoupper((string) ($r->service ?? 'MFS')),
                    'type_label' => strtoupper((string) ($r->type ?? 'request')),
                    'ref_code' => 'MFS-' . $r->id,
                    'user_id' => $r->user_id ? (int) $r->user_id : null,
                    'user_name' => $r->user_name ?: ('User #' . $r->user_id),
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
            $s = mb_strtolower($search);
            $items = $items->filter(static function (array $row) use ($s): bool {
                return str_contains(mb_strtolower((string) $row['ref_code']), $s)
                    || str_contains(mb_strtolower((string) $row['user_name']), $s)
                    || str_contains(mb_strtolower((string) $row['user_phone']), $s)
                    || str_contains(mb_strtolower((string) $row['target']), $s)
                    || str_contains(mb_strtolower((string) $row['service_label']), $s);
            });
        }

        $items = $items
            ->sortByDesc(static fn (array $row): int => strtotime((string) ($row['created_at'] ?? now())) ?: 0)
            ->values();

        $personalNumbers = $this->hasTable('personal_numbers')
            ? DB::table('personal_numbers')->where('is_active', 1)->orderBy('priority')->get()
            : collect();

        return view('admin.pending.requests', [
            'items' => $items,
            'counts' => $counts,
            'category' => $category,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'personalNumbers' => $personalNumbers,
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $request->validate([
            'category' => 'required|string',
            'id' => 'required|integer|min:1',
            'reference' => 'nullable|string|max:120',
            'note' => 'nullable|string|max:255',
        ]);

        $category = strtolower(trim((string) $request->input('category')));
        $id = (int) $request->input('id');
        $ref = trim((string) $request->input('reference', ''));
        $note = trim((string) $request->input('note', ''));

        $pushPayload = $this->approveSingleItem($category, $id, $ref, $note);

        if ($pushPayload) {
            $this->sendTargetedPushToUser(
                $pushPayload['user_id'],
                $pushPayload['title'],
                $pushPayload['body'],
                $pushPayload['data']
            );

            return back()->with('success', 'রিকোয়েস্ট সফলভাবে Approve করা হয়েছে এবং সংশ্লিষ্ট ইউজারকে পুশ নোটিফিকেশন পাঠানো হয়েছে।');
        }

        return back()->with('error', 'রিকোয়েস্ট Approve করা যায়নি বা এটি ইতিমধ্যে প্রসেসড হয়েছে।');
    }

    public function reject(Request $request): RedirectResponse
    {
        $request->validate([
            'category' => 'required|string',
            'id' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:255',
            'refund' => 'nullable|boolean',
        ]);

        $category = strtolower(trim((string) $request->input('category')));
        $id = (int) $request->input('id');
        $reason = trim((string) $request->input('reason', 'Rejected by admin'));
        $shouldRefund = (bool) $request->boolean('refund', true);

        $pushPayload = $this->rejectSingleItem($category, $id, $reason, $shouldRefund);

        if ($pushPayload) {
            $this->sendTargetedPushToUser(
                $pushPayload['user_id'],
                $pushPayload['title'],
                $pushPayload['body'],
                $pushPayload['data']
            );

            return back()->with('success', 'রিকোয়েস্ট ক্যানসেল/Reject করা হয়েছে, প্রয়োজনীয় ব্যালেন্স রিটার্ন ও পুশ নোটিফিকেশন পাঠানো হয়েছে।');
        }

        return back()->with('error', 'রিকোয়েস্ট Reject করা যায়নি বা এটি ইতিমধ্যে প্রসেসড হয়েছে।');
    }

    public function bulkAction(Request $request): RedirectResponse
    {
        $request->validate([
            'action' => 'required|in:approve,reject,delete',
            'selected' => 'required|array|min:1',
            'selected.*' => 'required|string',
            'reason' => 'nullable|string|max:255',
            'refund' => 'nullable|boolean',
        ]);

        $action = strtolower((string) $request->input('action'));
        $reason = trim((string) $request->input('reason', 'Cancelled in bulk by admin'));
        $shouldRefund = (bool) $request->boolean('refund', true);

        $processed = 0;
        $pushes = [];

        foreach ($request->input('selected', []) as $key) {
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

        foreach ($pushes as $p) {
            $this->sendTargetedPushToUser($p['user_id'], $p['title'], $p['body'], $p['data']);
        }

        return back()->with('success', $processed . 'টি রিকোয়েস্টের উপর ' . strtoupper($action) . ' অ্যাকশন সম্পন্ন হয়েছে।');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'category' => 'required|string',
            'id' => 'required|integer|min:1',
        ]);

        $deleted = $this->deleteSingleItem(
            strtolower(trim((string) $request->input('category'))),
            (int) $request->input('id')
        );

        return $deleted
            ? back()->with('success', 'রিকোয়েস্ট সফলভাবে ডিলিট করা হয়েছে।')
            : back()->with('error', 'রিকোয়েস্ট ডিলিট করা যায়নি।');
    }

    private function hasTable(string $table): bool
    {
        return Schema::hasTable($table);
    }

    private function getColumns(string $table): array
    {
        if (!isset($this->tableColumnsCache[$table])) {
            $this->tableColumnsCache[$table] = Schema::hasTable($table)
                ? Schema::getColumnListing($table)
                : [];
        }

        return $this->tableColumnsCache[$table];
    }

    private function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->getColumns($table), true);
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

    private function approveSingleItem(string $category, int $id, string $ref = '', string $note = ''): ?array
    {
        $pushPayload = null;

        try {
            DB::transaction(function () use ($category, $id, $ref, $note, &$pushPayload): void {
                if ($category === 'recharge' && $this->hasTable('modem_recharge_queue')) {
                    $row = DB::table('modem_recharge_queue')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || in_array($row->status, ['success', 'failed'], true)) {
                        return;
                    }

                    $trx = $ref !== '' ? $ref : ($row->provider_trx ?: 'ADMIN-OK-' . Str::upper(Str::random(6)));
                    $update = [
                        'status' => 'success',
                        'provider_trx' => $trx,
                        'updated_at' => now(),
                    ];
                    if ($this->hasColumn('modem_recharge_queue', 'completed_at')) {
                        $update['completed_at'] = now();
                    }
                    DB::table('modem_recharge_queue')->where('id', $id)->update($update);

                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => 'মোবাইল রিচার্জ সফল হয়েছে',
                        'body' => sprintf(
                            '%s (%s) নম্বরে ৳%s রিচার্জ সফলভাবে সম্পন্ন হয়েছে। Trx: %s',
                            $row->phone,
                            strtoupper((string) $row->operator),
                            number_format((float) $row->amount, 2),
                            $trx
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => 'recharge',
                            'request_id' => (string) $id,
                            'status' => 'success',
                            'amount' => (string) $row->amount,
                            'refunded' => '0',
                        ],
                    ];
                } elseif (in_array($category, self::OFFER_CATEGORIES, true) && $this->hasTable('offer_orders')) {
                    $row = DB::table('offer_orders')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || !in_array($row->status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $update = [
                        'status' => 'completed',
                        'updated_at' => now(),
                    ];
                    if ($this->hasColumn('offer_orders', 'reference_id')) {
                        $update['reference_id'] = $ref !== '' ? $ref : ($row->reference_id ?? null);
                    }
                    if ($this->hasColumn('offer_orders', 'admin_note')) {
                        $update['admin_note'] = $note !== '' ? $note : ($row->admin_note ?? null);
                    }
                    if ($this->hasColumn('offer_orders', 'admin_id')) {
                        $update['admin_id'] = auth()->id();
                    }
                    DB::table('offer_orders')->where('id', $id)->update($update);

                    $label = $this->categoryLabel($category);
                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => $label . ' সফল হয়েছে',
                        'body' => sprintf(
                            '%s নম্বরে "%s" (৳%s) সফলভাবে চালু হয়েছে।',
                            $row->phone,
                            $row->package_name,
                            number_format((float) $row->amount, 2)
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => $category,
                            'request_id' => (string) $id,
                            'status' => 'completed',
                            'amount' => (string) $row->amount,
                            'refunded' => '0',
                        ],
                    ];
                } elseif ($category === 'add_money' && $this->hasTable('add_money_requests')) {
                    $row = DB::table('add_money_requests')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || $row->status !== 'pending') {
                        return;
                    }

                    $credit = (float) ($row->total_credit > 0 ? $row->total_credit : $row->amount);
                    $walletCol = $row->wallet_type === 'drive' ? 'drive_balance' : 'balance';

                    if ($this->hasTable('users') && $this->hasColumn('users', $walletCol)) {
                        DB::table('users')->where('id', $row->user_id)->increment($walletCol, $credit);
                    }

                    $update = [
                        'status' => 'completed',
                        'updated_at' => now(),
                    ];
                    if ($this->hasColumn('add_money_requests', 'trx_id')) {
                        $update['trx_id'] = $ref !== '' ? $ref : ($row->trx_id ?? null);
                    }
                    if ($this->hasColumn('add_money_requests', 'admin_note')) {
                        $update['admin_note'] = $note !== '' ? $note : ($row->admin_note ?? null);
                    }
                    if ($this->hasColumn('add_money_requests', 'credited_at')) {
                        $update['credited_at'] = now();
                    }
                    DB::table('add_money_requests')->where('id', $id)->update($update);

                    $walletLabel = $row->wallet_type === 'drive' ? 'ড্রাইভ ওয়ালেট' : 'মেইন ব্যালেন্স';
                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => 'অ্যাড মানি সফল হয়েছে',
                        'body' => sprintf(
                            'আপনার %s-এ ৳%s যুক্ত হয়েছে (%s)।',
                            $walletLabel,
                            number_format($credit, 2),
                            strtoupper((string) $row->provider)
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => 'add_money',
                            'request_id' => (string) $id,
                            'status' => 'completed',
                            'amount' => (string) $credit,
                            'refunded' => '0',
                        ],
                    ];
                } elseif ($category === 'registration' && $this->hasTable('registration_requests')) {
                    $reg = DB::table('registration_requests')->where('id', $id)->lockForUpdate()->first();
                    if (!$reg || ($reg->status ?? '') === 'approved') {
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

                            $userData = [
                                'password' => $passwordVal !== '' ? $passwordVal : Hash::make(Str::random(12)),
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];

                            if ($this->hasColumn('users', 'name')) {
                                $userData['name'] = $nameVal;
                            }
                            if ($emailVal !== '' && $this->hasColumn('users', 'email')) {
                                $userData['email'] = $emailVal;
                            }
                            if ($phoneVal !== '' && $this->hasColumn('users', 'phone')) {
                                $userData['phone'] = $phoneVal;
                            }
                            foreach (['username', 'pin_hash', 'reseller_level_id'] as $col) {
                                if ($this->hasColumn('users', $col) && isset($reg->{$col})) {
                                    $userData[$col] = $reg->{$col};
                                }
                            }

                            $createdUserId = DB::table('users')->insertGetId($userData);
                        } else {
                            $createdUserId = (int) $existing->id;
                        }
                    }

                    $update = [
                        'status' => 'approved',
                        'updated_at' => now(),
                    ];
                    if ($this->hasColumn('registration_requests', 'is_paid')) {
                        $update['is_paid'] = 1;
                    }
                    if ($this->hasColumn('registration_requests', 'payment_ref')) {
                        $update['payment_ref'] = $ref !== '' ? $ref : ($reg->payment_ref ?? null);
                    }
                    if ($this->hasColumn('registration_requests', 'created_user_id') && $createdUserId) {
                        $update['created_user_id'] = $createdUserId;
                    }
                    DB::table('registration_requests')->where('id', $id)->update($update);

                    if ($createdUserId) {
                        $pushPayload = [
                            'user_id' => (int) $createdUserId,
                            'title' => 'অ্যাকাউন্ট অনুমোদিত হয়েছে',
                            'body' => 'আপনার রেজিস্ট্রেশন রিকোয়েস্ট সফলভাবে অনুমোদিত হয়েছে। এখন লগইন করে সেবা ব্যবহার করতে পারবেন।',
                            'data' => [
                                'type' => 'registration_approved',
                                'category' => 'registration',
                                'request_id' => (string) $id,
                                'status' => 'approved',
                            ],
                        ];
                    }
                } elseif ($category === 'mfs' && $this->hasTable('mobile_banking_requests')) {
                    $row = DB::table('mobile_banking_requests')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || $row->status !== 'pending') {
                        return;
                    }

                    DB::table('mobile_banking_requests')->where('id', $id)->update([
                        'status' => 'approved',
                        'updated_at' => now(),
                    ]);

                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => 'মোবাইল ব্যাংকিং সফল হয়েছে',
                        'body' => sprintf(
                            '%s (%s) নম্বরে ৳%s রিকোয়েস্ট সফলভাবে সম্পন্ন হয়েছে।',
                            $row->number,
                            strtoupper((string) $row->service),
                            number_format((float) $row->amount, 2)
                        ),
                        'data' => [
                            'type' => 'request_approved',
                            'category' => 'mfs',
                            'request_id' => (string) $id,
                            'status' => 'approved',
                            'amount' => (string) $row->amount,
                            'refunded' => '0',
                        ],
                    ];
                }
            });
        } catch (\Throwable $e) {
            Log::error('Approve error [' . $category . '#' . $id . ']: ' . $e->getMessage());
            return null;
        }

        return $pushPayload;
    }

    private function rejectSingleItem(string $category, int $id, string $reason = 'Rejected by admin', bool $shouldRefund = true): ?array
    {
        $pushPayload = null;

        try {
            DB::transaction(function () use ($category, $id, $reason, $shouldRefund, &$pushPayload): void {
                if ($category === 'recharge' && $this->hasTable('modem_recharge_queue')) {
                    $row = DB::table('modem_recharge_queue')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || in_array($row->status, ['success', 'failed'], true)) {
                        return;
                    }

                    $refundAmt = (float) $row->amount;
                    $refunded = false;
                    if ($shouldRefund && $this->hasTable('users') && $this->hasColumn('users', 'balance')) {
                        DB::table('users')->where('id', $row->user_id)->increment('balance', $refundAmt);
                        $refunded = true;
                    }

                    $update = [
                        'status' => 'failed',
                        'updated_at' => now(),
                    ];
                    if ($this->hasColumn('modem_recharge_queue', 'failure_reason')) {
                        $update['failure_reason'] = $reason;
                    }
                    if ($this->hasColumn('modem_recharge_queue', 'completed_at')) {
                        $update['completed_at'] = now();
                    }
                    DB::table('modem_recharge_queue')->where('id', $id)->update($update);

                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => 'মোবাইল রিচার্জ বাতিল ও রিফান্ড',
                        'body' => $refunded
                            ? sprintf('%s নম্বরের ৳%s রিচার্জ বাতিল হয়েছে। ৳%s ব্যালেন্স রিটার্ন করা হয়েছে। কারণ: %s', $row->phone, number_format($refundAmt, 2), number_format($refundAmt, 2), $reason)
                            : sprintf('%s নম্বরের ৳%s রিচার্জ বাতিল হয়েছে। কারণ: %s', $row->phone, number_format($refundAmt, 2), $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => 'recharge',
                            'request_id' => (string) $id,
                            'status' => 'failed',
                            'amount' => (string) $refundAmt,
                            'refunded' => $refunded ? '1' : '0',
                        ],
                    ];
                } elseif (in_array($category, self::OFFER_CATEGORIES, true) && $this->hasTable('offer_orders')) {
                    $row = DB::table('offer_orders')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || !in_array($row->status, ['pending', 'processing'], true)) {
                        return;
                    }

                    $refundAmt = (float) $row->amount;
                    $refunded = false;
                    $walletLabel = 'মেইন ব্যালেন্স';
                    if ($shouldRefund && $this->hasTable('users')) {
                        $col = ($row->wallet_type === 'drive' && $this->hasColumn('users', 'drive_balance'))
                            ? 'drive_balance'
                            : 'balance';
                        $walletLabel = $col === 'drive_balance' ? 'ড্রাইভ ওয়ালেট' : 'মেইন ব্যালেন্স';
                        DB::table('users')->where('id', $row->user_id)->increment($col, $refundAmt);
                        $refunded = true;
                    }

                    $update = [
                        'status' => 'failed',
                        'updated_at' => now(),
                    ];
                    if ($this->hasColumn('offer_orders', 'admin_reason')) {
                        $update['admin_reason'] = $reason;
                    }
                    if ($this->hasColumn('offer_orders', 'failure_reason')) {
                        $update['failure_reason'] = $reason;
                    }
                    if ($this->hasColumn('offer_orders', 'admin_id')) {
                        $update['admin_id'] = auth()->id();
                    }
                    DB::table('offer_orders')->where('id', $id)->update($update);

                    $label = $this->categoryLabel($category);
                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => $label . ' বাতিল ও রিফান্ড',
                        'body' => $refunded
                            ? sprintf('"%s" (৳%s) অর্ডার বাতিল হয়েছে। %s-এ ৳%s রিটার্ন করা হয়েছে। কারণ: %s', $row->package_name, number_format($refundAmt, 2), $walletLabel, number_format($refundAmt, 2), $reason)
                            : sprintf('"%s" (৳%s) অর্ডার বাতিল হয়েছে। কারণ: %s', $row->package_name, number_format($refundAmt, 2), $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => $category,
                            'request_id' => (string) $id,
                            'status' => 'failed',
                            'amount' => (string) $refundAmt,
                            'refunded' => $refunded ? '1' : '0',
                        ],
                    ];
                } elseif ($category === 'add_money' && $this->hasTable('add_money_requests')) {
                    $row = DB::table('add_money_requests')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || $row->status !== 'pending') {
                        return;
                    }

                    $update = [
                        'status' => 'cancelled',
                        'updated_at' => now(),
                    ];
                    if ($this->hasColumn('add_money_requests', 'admin_note')) {
                        $update['admin_note'] = $reason;
                    }
                    DB::table('add_money_requests')->where('id', $id)->update($update);

                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => 'অ্যাড মানি বাতিল হয়েছে',
                        'body' => sprintf('আপনার ৳%s অ্যাড মানি রিকোয়েস্ট বাতিল করা হয়েছে। কারণ: %s', number_format((float) $row->amount, 2), $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => 'add_money',
                            'request_id' => (string) $id,
                            'status' => 'cancelled',
                            'amount' => (string) $row->amount,
                            'refunded' => '0',
                        ],
                    ];
                } elseif ($category === 'registration' && $this->hasTable('registration_requests')) {
                    $reg = DB::table('registration_requests')->where('id', $id)->lockForUpdate()->first();
                    if (!$reg) {
                        return;
                    }

                    DB::table('registration_requests')->where('id', $id)->update([
                        'status' => 'rejected',
                        'updated_at' => now(),
                    ]);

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
                            ],
                        ];
                    }
                } elseif ($category === 'mfs' && $this->hasTable('mobile_banking_requests')) {
                    $row = DB::table('mobile_banking_requests')->where('id', $id)->lockForUpdate()->first();
                    if (!$row || $row->status !== 'pending') {
                        return;
                    }

                    $refundAmt = (float) ($row->total_amount ?? $row->amount ?? 0);
                    $refunded = false;
                    if ($shouldRefund && $this->hasTable('users') && $this->hasColumn('users', 'balance')) {
                        DB::table('users')->where('id', $row->user_id)->increment('balance', $refundAmt);
                        $refunded = true;
                    }

                    DB::table('mobile_banking_requests')->where('id', $id)->update([
                        'status' => 'rejected',
                        'updated_at' => now(),
                    ]);

                    $pushPayload = [
                        'user_id' => (int) $row->user_id,
                        'title' => 'মোবাইল ব্যাংকিং বাতিল ও রিফান্ড',
                        'body' => $refunded
                            ? sprintf('%s নম্বরের রিকোয়েস্ট বাতিল হয়েছে। ৳%s ব্যালেন্স রিটার্ন করা হয়েছে। কারণ: %s', $row->number, number_format($refundAmt, 2), $reason)
                            : sprintf('%s নম্বরের রিকোয়েস্ট বাতিল হয়েছে। কারণ: %s', $row->number, $reason),
                        'data' => [
                            'type' => 'request_rejected',
                            'category' => 'mfs',
                            'request_id' => (string) $id,
                            'status' => 'rejected',
                            'amount' => (string) $refundAmt,
                            'refunded' => $refunded ? '1' : '0',
                        ],
                    ];
                }
            });
        } catch (\Throwable $e) {
            Log::error('Reject error [' . $category . '#' . $id . ']: ' . $e->getMessage());
            return null;
        }

        return $pushPayload;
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
        } catch (\Throwable $e) {
            Log::error('Delete error [' . $category . '#' . $id . ']: ' . $e->getMessage());
            return false;
        }
    }

    private function sendTargetedPushToUser(int $userId, string $title, string $body, array $data = []): void
    {
        if ($userId <= 0) {
            return;
        }

        $tokens = $this->collectUserFcmTokens($userId);

        try {
            if ($this->hasTable('user_notifications')) {
                DB::table('user_notifications')->insert([
                    'user_id' => $userId,
                    'title' => $title,
                    'body' => $body,
                    'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                    'is_read' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to save user_notifications row: ' . $e->getMessage());
        }

        if (empty($tokens)) {
            return;
        }

        $projectId = (string) (config('services.fcm.project_id') ?: env('FCM_PROJECT_ID', ''));
        $credentialsPath = (string) (config('services.fcm.credentials') ?: env('FCM_CREDENTIALS_PATH', ''));

        if ($projectId !== '' && $credentialsPath !== '' && is_file($credentialsPath)) {
            $accessToken = $this->getFcmV1AccessToken($credentialsPath);
            if ($accessToken) {
                foreach ($tokens as $token) {
                    try {
                        Http::timeout(8)
                            ->withToken($accessToken)
                            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                                'message' => [
                                    'token' => $token,
                                    'notification' => [
                                        'title' => $title,
                                        'body' => $body,
                                    ],
                                    'data' => array_map(
                                        static fn ($v): string => (string) $v,
                                        array_merge($data, [
                                            'user_id' => (string) $userId,
                                            'title' => $title,
                                            'body' => $body,
                                        ])
                                    ),
                                    'android' => [
                                        'priority' => 'HIGH',
                                        'notification' => ['sound' => 'default'],
                                    ],
                                ],
                            ]);
                    } catch (\Throwable $e) {
                        Log::warning('FCM v1 push failed for user #' . $userId . ': ' . $e->getMessage());
                    }
                }

                return;
            }
        }

        $serverKey = (string) (config('services.fcm.server_key') ?: env('FCM_SERVER_KEY', ''));
        if ($serverKey === '') {
            Log::info('FCM credentials not configured; skipped external FCM push for user #' . $userId);
            return;
        }

        foreach ($tokens as $token) {
            try {
                Http::timeout(8)
                    ->withHeaders([
                        'Authorization' => 'key=' . $serverKey,
                        'Content-Type' => 'application/json',
                    ])
                    ->post('https://fcm.googleapis.com/fcm/send', [
                        'to' => $token,
                        'priority' => 'high',
                        'notification' => [
                            'title' => $title,
                            'body' => $body,
                            'sound' => 'default',
                        ],
                        'data' => array_merge($data, [
                            'user_id' => (string) $userId,
                            'title' => $title,
                            'body' => $body,
                        ]),
                    ]);
            } catch (\Throwable $e) {
                Log::warning('FCM legacy push failed for user #' . $userId . ': ' . $e->getMessage());
            }
        }
    }

    private function getFcmV1AccessToken(string $credentialsPath): ?string
    {
        return Cache::remember('fcm_v1_access_token_' . md5($credentialsPath), 3000, function () use ($credentialsPath): ?string {
            try {
                $json = json_decode((string) file_get_contents($credentialsPath), true);
                if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
                    return null;
                }

                $now = time();
                $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
                $claim = $this->base64UrlEncode((string) json_encode([
                    'iss' => $json['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => $json['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                    'iat' => $now,
                    'exp' => $now + 3600,
                ]));

                $signature = '';
                $key = openssl_pkey_get_private($json['private_key']);
                if (!$key || !openssl_sign($header . '.' . $claim, $signature, $key, OPENSSL_ALGO_SHA256)) {
                    return null;
                }

                $jwt = $header . '.' . $claim . '.' . $this->base64UrlEncode($signature);

                $res = Http::timeout(8)->asForm()->post($json['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

                return $res->ok() ? ($res->json('access_token') ?: null) : null;
            } catch (\Throwable $e) {
                Log::warning('FCM v1 token generation failed: ' . $e->getMessage());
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
                $tokenCol = collect(['token', 'fcm_token', 'device_token'])->first(static fn (string $c): bool => in_array($c, $cols, true));
                if (!$tokenCol) {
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
                $user = DB::table('users')->where('id', $userId)->first();
                if ($user) {
                    foreach (['fcm_token', 'device_token'] as $col) {
                        if (isset($user->{$col}) && trim((string) $user->{$col}) !== '') {
                            $tokens[] = trim((string) $user->{$col});
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Error collecting FCM tokens for user #' . $userId . ': ' . $e->getMessage());
        }

        return array_values(array_unique($tokens));
    }
}
