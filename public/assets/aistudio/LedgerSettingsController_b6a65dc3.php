<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LedgerSettingsController extends Controller
{
    public function index()
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $settings = DB::table('ledger_settings')->where('user_id', $userId)->first();

        return view('user.ledger.settings', compact('settings'));
    }

    public function update(Request $request)
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        $data = $request->validate([
            'theme_color' => ['required', 'in:green,blue,purple,dark,orange,red,custom'],
            'custom_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'dark_mode' => ['nullable', 'boolean'],
            'language' => ['required', 'in:bn,en'],
            'currency' => ['required', 'in:BDT'],
            'dashboard_cards' => ['nullable', 'array'],
            'dashboard_cards.*' => ['string', 'max:50'],
            'card_layout' => ['required', 'in:grid,list,compact'],
            'icon_style' => ['required', 'in:rounded,outline,solid'],
            'receipt_design' => ['required', 'in:default,classic,modern'],
            'pdf_design' => ['required', 'in:default,classic,modern'],
            'due_reminder_enabled' => ['nullable', 'boolean'],
            'payment_reminder_enabled' => ['nullable', 'boolean'],
        ]);

        $settings = [
            'theme_color' => $data['theme_color'],
            'custom_color' => $data['custom_color'] ?? null,
            'dark_mode' => (int) ($data['dark_mode'] ?? 0),
            'language' => $data['language'],
            'currency' => $data['currency'],
            'dashboard_cards' => json_encode($data['dashboard_cards'] ?? [], JSON_UNESCAPED_UNICODE),
            'card_layout' => $data['card_layout'],
            'icon_style' => $data['icon_style'],
            'receipt_design' => $data['receipt_design'],
            'pdf_design' => $data['pdf_design'],
            'due_reminder_enabled' => (int) ($data['due_reminder_enabled'] ?? 0),
            'payment_reminder_enabled' => (int) ($data['payment_reminder_enabled'] ?? 0),
            'updated_at' => now(),
        ];

        DB::table('ledger_settings')->updateOrInsert(
            ['user_id' => $userId],
            array_merge($settings, ['created_at' => now()])
        );

        return back()->with('success', 'Tally Khata settings updated.');
    }

    public function reset()
    {
        $userId = Auth::guard('web')->id();
        abort_unless($userId, 403);

        DB::table('ledger_settings')->updateOrInsert(
            ['user_id' => $userId],
            [
                'theme_color' => 'green', 'custom_color' => null,
                'dark_mode' => 0, 'language' => 'bn', 'currency' => 'BDT',
                'dashboard_cards' => json_encode(['customer_count', 'total_due', 'today_collection', 'recent_transactions']),
                'card_layout' => 'grid', 'icon_style' => 'rounded',
                'receipt_design' => 'default', 'pdf_design' => 'default',
                'due_reminder_enabled' => 1, 'payment_reminder_enabled' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]
        );

        return back()->with('success', 'Settings restored to default.');
    }
}
