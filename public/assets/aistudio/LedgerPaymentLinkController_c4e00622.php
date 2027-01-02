<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LedgerPaymentLinkController extends Controller
{
    /** List links belonging to the authenticated user's own customers. */
    public function index()
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $links = DB::table('ledger_payment_links as l')
            ->join('ledger_customers as c', 'c.id', '=', 'l.customer_id')
            ->where('l.user_id', $userId)
            ->where('c.user_id', $userId)
            ->select('l.*', 'c.name as customer_name', 'c.phone as customer_phone')
            ->orderByDesc('l.id')
            ->paginate(20);

        $customers = DB::table('ledger_customers')
            ->where('user_id', $userId)->where('status', 'active')
            ->whereNull('archived_at')->whereNull('deleted_at')
            ->orderBy('name')->get(['id', 'name', 'current_balance']);

        return view('user.ledger.payment-links', compact('links', 'customers'));
    }

    /** Create a shareable link record only; no gateway payment is initiated here. */
    public function store(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'title' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $customerExists = DB::table('ledger_customers')
            ->where('id', $data['customer_id'])
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereNull('archived_at')->whereNull('deleted_at')
            ->exists();

        abort_unless($customerExists, 404, 'Customer not found.');

        $token = Str::random(64);
        DB::table('ledger_payment_links')->insert([
            'user_id' => $userId,
            'customer_id' => $data['customer_id'],
            'link_token' => $token,
            'amount' => round((float) $data['amount'], 2),
            'title' => $data['title'] ?? 'Customer payment',
            'description' => $data['description'] ?? null,
            'status' => 'pending',
            'expires_at' => $data['expires_at'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The public payment page route will be added later. This is a shareable
        // URL placeholder and does not accept or verify money by itself.
        $shareUrl = url('/ledger/pay/' . $token);

        return redirect()->route('user.ledger.payment-links.index')
            ->with('success', 'Payment link created. Gateway payment is not enabled yet.')
            ->with('share_url', $shareUrl);
    }

    /** Cancel an unpaid link; keep the record for audit history. */
    public function cancel(int $paymentLink)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $updated = DB::table('ledger_payment_links')
            ->where('id', $paymentLink)
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled', 'updated_at' => now()]);

        abort_unless($updated, 404);

        return back()->with('success', 'Payment link cancelled. The record has been retained.');
    }
}
