<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class LedgerReportController extends Controller
{
    public function index(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());

        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $transactions = DB::table('ledger_transactions as t')
            ->join('ledger_customers as c', 'c.id', '=', 't.customer_id')
            ->where('t.user_id', $userId)->where('c.user_id', $userId)
            ->whereBetween('t.transaction_date', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->whereNull('t.archived_at')->whereNull('t.deleted_at')
            ->select('t.*', 'c.name as customer_name')
            ->orderBy('t.transaction_date')->get();

        $totalDebit = (float) $transactions->where('transaction_type', 'debit')->sum('amount');
        $totalCredit = (float) $transactions->where('transaction_type', 'credit')->sum('amount');

        $totalExpense = (float) DB::table('ledger_expenses')->where('user_id', $userId)
            ->whereBetween('expense_date', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->whereNull('archived_at')->whereNull('deleted_at')->sum('amount');

        $customerDue = (float) DB::table('ledger_customers')->where('user_id', $userId)
            ->whereNull('archived_at')->whereNull('deleted_at')->sum('current_balance');

        return view('user.ledger.reports', compact(
            'transactions', 'from', 'to', 'totalDebit', 'totalCredit', 'totalExpense', 'customerDue'
        ));
    }
}
