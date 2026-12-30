<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\OfferRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RegularPackController extends Controller
{
    public function __construct(
        private readonly OfferRequestService $offerRequests
    ) {
    }

    public function index(Request $request)
    {
        $user = Auth::guard('web')->user();

        $operators = collect();
        if (Schema::hasTable('operators')) {
            $query = DB::table('operators');
            if (Schema::hasColumn('operators', 'status')) {
                $query->whereIn('status', [1, '1', 'active', 'ACTIVE', 'enabled', 'ENABLED']);
            }
            if (Schema::hasColumn('operators', 'sort_order')) {
                $query->orderBy('sort_order');
            }
            $operators = $query->orderBy('id')->get()->map(function ($row) {
                $arr = (array) $row;
                $logo = $arr['logo_path'] ?? $arr['logo'] ?? $arr['icon'] ?? $arr['image'] ?? null;
                if (is_string($logo) && $logo !== '' && !Str::startsWith($logo, ['http://', 'https://', '//'])) {
                    $clean = ltrim($logo, '/');
                    if (file_exists(public_path($clean))) {
                        $logo = asset($clean);
                    } elseif (!Str::startsWith($clean, 'storage/') && file_exists(public_path('storage/' . $clean))) {
                        $logo = asset('storage/' . $clean);
                    } else {
                        $logo = asset($clean);
                    }
                }
                return [
                    'id'   => (int) $arr['id'],
                    'code' => strtoupper(trim((string) ($arr['code'] ?? $arr['short_name'] ?? $arr['slug'] ?? $arr['name'] ?? $arr['id']))),
                    'name' => trim((string) ($arr['name'] ?? $arr['title'] ?? $arr['code'] ?? '')),
                    'logo' => $logo,
                ];
            })->values();
        }

        $selectedOperator = trim((string) $request->query('operator', ''));
        $selectedOp = $operators->first(function ($op) use ($selectedOperator) {
            if ($selectedOperator === '') {
                return false;
            }
            $upper = strtoupper($selectedOperator);
            return strtoupper($op['code']) === $upper
                || strtoupper($op['name']) === $upper
                || (string) $op['id'] === $selectedOperator;
        });

        $offers = collect();
        if ($selectedOp && Schema::hasTable('regular_packages')) {
            $offers = DB::table('regular_packages')
                ->where('operator_id', $selectedOp['id'])
                ->where('is_active', 1)
                ->whereIn('status', ['active', 'ACTIVE', 'enabled', '1'])
                ->orderByDesc('is_featured')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn ($r) => (array) $r);
        }

        $rawUser = $user ? DB::table('users')->where('id', $user->id)->first() : null;
        $balance = $rawUser && property_exists($rawUser, 'balance') ? (float) $rawUser->balance : 0.0;

        return view('user.regular.index', [
            'operators'        => $operators,
            'offers'           => $offers,
            'selectedOperator' => $selectedOp ? $selectedOp['code'] : null,
            'balance'          => $balance,
            'regularBalance'   => $balance,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'package_id'   => ['nullable', 'integer', 'min:1'],
            'offer_id'     => ['nullable', 'integer', 'min:1'],
            'operator'     => ['nullable', 'string', 'max:32'],
            'operator_id'  => ['nullable', 'integer', 'min:1'],
            'number'       => ['required', 'string', 'regex:/^(?:\+?88)?01[3-9][0-9]{8}$/'],
            'pin'          => ['required', 'string', 'min:4', 'max:6'],
            'notify_admin' => ['nullable'],
        ]);

        $packageId = (int) ($validated['package_id'] ?? $validated['offer_id'] ?? 0);
        if ($packageId <= 0) {
            return back()->withInput()->with('error', 'একটি বৈধ রেগুলার অফার নির্বাচন করুন।');
        }

        $user = Auth::guard('web')->user();
        if (!$user || !function_exists('demo5VerifyUserPin') || !demo5VerifyUserPin($user, (string) $validated['pin'])) {
            return back()->withInput()->with('error', 'ভুল Security PIN দিয়েছেন! অর্ডার বাতিল হয়েছে।');
        }

        $result = $this->offerRequests->submitRequest(
            requestType: 'regular',
            userId: (int) $user->id,
            packageId: $packageId,
            rawNumber: (string) $validated['number'],
            operatorCode: $validated['operator'] ?? null,
            operatorId: isset($validated['operator_id']) ? (int) $validated['operator_id'] : null,
            notifyAdmin: $request->boolean('notify_admin', true)
        );

        if (!$result['ok']) {
            return back()->withInput()->with('error', $result['message']);
        }

        $ref = $result['order_number'] ?? ('#' . $result['request_id']);
        return redirect()
            ->route('user.regular-pack', ['operator' => $result['operator_code']])
            ->with('success', $result['message'] . ' (Ref: ' . $ref . ')');
    }
}
