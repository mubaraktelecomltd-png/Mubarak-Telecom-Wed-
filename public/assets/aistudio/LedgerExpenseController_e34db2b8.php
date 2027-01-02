<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LedgerExpenseController extends Controller
{
    public function index()
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $expenses = DB::table('ledger_expenses as e')
            ->leftJoin('ledger_expense_categories as c', function ($join) use ($userId) {
                $join->on('c.id', '=', 'e.category_id')->where('c.user_id', '=', $userId);
            })
            ->where('e.user_id', $userId)
            ->whereNull('e.archived_at')->whereNull('e.deleted_at')
            ->select('e.*', 'c.name as category_name')
            ->orderByDesc('e.expense_date')->paginate(25);

        $totalExpense = (float) DB::table('ledger_expenses')->where('user_id', $userId)
            ->whereNull('archived_at')->whereNull('deleted_at')->sum('amount');

        $categories = DB::table('ledger_expense_categories')->where('user_id', $userId)
            ->where('status', 1)->orderBy('name')->get();

        return view('user.ledger.expenses', compact('expenses', 'totalExpense', 'categories'));
    }

    public function store(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $data = $request->validate([
            'category_id' => ['nullable', 'integer'],
            'expense_title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'payment_method' => ['required', 'in:cash,bkash,nagad,rocket,bank,other'],
            'description' => ['nullable', 'string', 'max:5000'],
            'expense_date' => ['required', 'date'],
        ]);

        if (!empty($data['category_id'])) {
            $exists = DB::table('ledger_expense_categories')->where('id', $data['category_id'])
                ->where('user_id', $userId)->exists();
            abort_unless($exists, 404, 'Expense category not found.');
        }

        DB::table('ledger_expenses')->insert([
            'user_id' => $userId,
            'category_id' => $data['category_id'] ?? null,
            'expense_title' => $data['expense_title'],
            'amount' => round((float) $data['amount'], 2),
            'payment_method' => $data['payment_method'],
            'description' => $data['description'] ?? null,
            'expense_date' => $data['expense_date'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('user.ledger.expenses.index')->with('success', 'Expense saved successfully.');
    }

    public function storeCategory(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:30'],
        ]);

        DB::table('ledger_expense_categories')->insert([
            'user_id' => $userId,
            'name' => $data['name'],
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'is_default' => 0,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Expense category created.');
    }

    public function archive(int $expense)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $updated = DB::table('ledger_expenses')->where('id', $expense)->where('user_id', $userId)
            ->whereNull('archived_at')->whereNull('deleted_at')
            ->update(['archived_at' => now(), 'updated_at' => now()]);

        abort_unless($updated, 404);
        return back()->with('success', 'Expense archived.');
    }
}
