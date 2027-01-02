<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LedgerCustomerController extends Controller
{
    public function index(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $customers = DB::table('ledger_customers')
            ->where('user_id', $userId)
            ->whereNull('archived_at')
            ->whereNull('deleted_at')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->string('search')->toString());
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('user.ledger.customers', compact('customers'));
    }

    public function create()
    {
        return view('user.ledger.customer-create');
    }

    public function store(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:25'],
            'address' => ['nullable', 'string', 'max:5000'],
            'note' => ['nullable', 'string', 'max:5000'],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
        ]);

        DB::transaction(function () use ($data, $userId) {
            $opening = round((float) ($data['opening_balance'] ?? 0), 2);
            $customerId = DB::table('ledger_customers')->insertGetId([
                'user_id' => $userId,
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'note' => $data['note'] ?? null,
                'opening_balance' => $opening,
                'current_balance' => $opening,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($opening > 0) {
                DB::table('ledger_transactions')->insert([
                    'user_id' => $userId,
                    'customer_id' => $customerId,
                    'transaction_type' => 'opening',
                    'amount' => $opening,
                    'balance_before' => 0,
                    'balance_after' => $opening,
                    'description' => 'Opening balance',
                    'transaction_date' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return redirect()->route('user.ledger.customers.index')->with('success', 'Customer added successfully.');
    }

    public function show(int $customer)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $customer = DB::table('ledger_customers')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->whereNull('archived_at')
            ->where('id', $customer)
            ->first();

        abort_unless($customer, 404);

        $transactions = DB::table('ledger_transactions')
            ->where('user_id', $userId)
            ->where('customer_id', $customer->id)
            ->whereNull('deleted_at')
            ->whereNull('archived_at')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(30);

        return view('user.ledger.customer-details', compact('customer', 'transactions'));
    }

    public function edit(int $customer)
    {
        $customer = $this->ownedCustomer($customer);
        return view('user.ledger.customer-edit', compact('customer'));
    }

    public function update(Request $request, int $customer)
    {
        $userId = Auth::guard('web')->id();
        $owned = $this->ownedCustomer($customer);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:25'],
            'address' => ['nullable', 'string', 'max:5000'],
            'note' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        DB::table('ledger_customers')->where('id', $owned->id)->where('user_id', $userId)
            ->update(array_merge($data, ['updated_at' => now()]));

        return redirect()->route('user.ledger.customers.show', $owned->id)->with('success', 'Customer updated successfully.');
    }

    /** Archive only; financial history is retained. */
    public function archive(int $customer)
    {
        $userId = Auth::guard('web')->id();
        $owned = $this->ownedCustomer($customer);

        DB::table('ledger_customers')->where('id', $owned->id)->where('user_id', $userId)
            ->update(['archived_at' => now(), 'updated_at' => now()]);

        return redirect()->route('user.ledger.customers.index')->with('success', 'Customer archived. Transaction history has been retained.');
    }

    private function ownedCustomer(int $customer)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $record = DB::table('ledger_customers')
            ->where('id', $customer)
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->whereNull('archived_at')
            ->first();

        abort_unless($record, 404);
        return $record;
    }
}
