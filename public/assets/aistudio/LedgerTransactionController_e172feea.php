<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LedgerTransactionController extends Controller
{
    public function index(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $transactions = DB::table('ledger_transactions as t')
            ->join('ledger_customers as c', 'c.id', '=', 't.customer_id')
            ->where('t.user_id', $userId)
            ->where('c.user_id', $userId)
            ->whereNull('t.archived_at')
            ->whereNull('t.deleted_at')
            ->when($request->filled('type'), fn ($q) => $q->where('t.transaction_type', $request->input('type')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('t.customer_id', $request->integer('customer_id')))
            ->select('t.*', 'c.name as customer_name', 'c.phone as customer_phone')
            ->orderByDesc('t.transaction_date')
            ->orderByDesc('t.id')
            ->paginate(30)
            ->withQueryString();

        return view('user.ledger.history', compact('transactions'));
    }

    public function create(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $customers = DB::table('ledger_customers')
            ->where('user_id', $userId)->where('status', 'active')
            ->whereNull('archived_at')->whereNull('deleted_at')
            ->orderBy('name')->get(['id', 'name', 'phone', 'current_balance']);

        $selectedCustomerId = $request->integer('customer_id') ?: null;
        return view('user.ledger.transaction-create', compact('customers', 'selectedCustomerId'));
    }

    public function store(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'transaction_type' => ['required', 'in:debit,credit'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'description' => ['nullable', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:100'],
            'payment_method' => ['nullable', 'in:cash,bkash,nagad,rocket,bank,other'],
            'transaction_date' => ['nullable', 'date'],
        ]);

        $transactionId = DB::transaction(function () use ($data, $userId) {
            $customer = DB::table('ledger_customers')
                ->where('id', $data['customer_id'])
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->whereNull('archived_at')
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            abort_unless($customer, 404, 'Customer not found.');

            $amount = round((float) $data['amount'], 2);
            $before = round((float) $customer->current_balance, 2);
            $after = $data['transaction_type'] === 'debit'
                ? $before + $amount
                : $before - $amount;

            $id = DB::table('ledger_transactions')->insertGetId([
                'user_id' => $userId,
                'customer_id' => $customer->id,
                'transaction_no' => 'LK-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(5)),
                'transaction_type' => $data['transaction_type'],
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'description' => $data['description'] ?? null,
                'reference' => $data['reference'] ?? null,
                'payment_method' => $data['payment_method'] ?? null,
                'transaction_date' => $data['transaction_date'] ?? now(),
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('ledger_customers')->where('id', $customer->id)->where('user_id', $userId)
                ->update(['current_balance' => $after, 'updated_at' => now()]);

            return $id;
        });

        return redirect()->route('user.ledger.customers.show', $data['customer_id'])
            ->with('success', 'Transaction recorded successfully.');
    }

    /** Archive a transaction without deleting the financial record. */
    public function archive(int $transaction)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $record = DB::table('ledger_transactions')
            ->where('id', $transaction)->where('user_id', $userId)
            ->whereNull('deleted_at')->whereNull('archived_at')->first();
        abort_unless($record, 404);

        // Do not archive an individual posted transaction here: hiding it without
        // reversing/recalculating the customer's balance would break the ledger.
        return back()->withErrors(['transaction' => 'Posted financial transactions cannot be hidden individually. Use a controlled reversal/adjustment workflow.']);
    }
}
