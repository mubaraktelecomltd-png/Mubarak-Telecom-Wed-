<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LedgerController extends Controller
{
    /** Show the authenticated user's Tally Khata dashboard. */
    public function index(): View
    {
        $userId = Auth::guard('web')->id();

        abort_unless($userId, 403);

        $activation = DB::table('ledger_activations')
            ->where('user_id', $userId)
            ->where('is_active', 1)
            ->first();

        abort_unless($activation, 403, 'Tally Khata is not activated for this account.');

        $customers = DB::table('ledger_customers')
            ->where('user_id', $userId)
            ->whereNull('archived_at')
            ->whereNull('deleted_at');

        $totalCustomers = (clone $customers)->where('status', 'active')->count();
        $totalDue = (float) (clone $customers)->sum('current_balance');

        $todayCollection = (float) DB::table('ledger_transactions')
            ->where('user_id', $userId)
            ->where('transaction_type', 'credit')
            ->whereDate('transaction_date', today())
            ->whereNull('archived_at')
            ->whereNull('deleted_at')
            ->sum('amount');

        $todayExpense = (float) DB::table('ledger_expenses')
            ->where('user_id', $userId)
            ->whereDate('expense_date', today())
            ->whereNull('archived_at')
            ->whereNull('deleted_at')
            ->sum('amount');

        $recentTransactions = DB::table('ledger_transactions as t')
            ->join('ledger_customers as c', 'c.id', '=', 't.customer_id')
            ->where('t.user_id', $userId)
            ->where('c.user_id', $userId)
            ->whereNull('t.archived_at')
            ->whereNull('t.deleted_at')
            ->select('t.*', 'c.name as customer_name', 'c.phone as customer_phone')
            ->orderByDesc('t.transaction_date')
            ->orderByDesc('t.id')
            ->limit(10)
            ->get();

        $settings = DB::table('ledger_settings')->where('user_id', $userId)->first();

        return view('user.ledger.index', compact(
            'totalCustomers', 'totalDue', 'todayCollection', 'todayExpense',
            'recentTransactions', 'settings'
        ));
    }
}
