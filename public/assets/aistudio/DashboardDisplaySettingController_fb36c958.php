<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DashboardDisplaySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardDisplaySettingController extends Controller
{
    public function index()
    {
        $settings = DashboardDisplaySetting::getAllSettings();

        return view(
            'admin.dashboard-display-settings.index',
            compact('settings')
        );
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:10000'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['settings'] as $key => $value) {
                if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $key)) {
                    continue;
                }

                DashboardDisplaySetting::setValue($key, $value);
            }
        });

        return redirect()
            ->route('admin.dashboard-icons.settings')
            ->with('success', 'Dashboard display settings saved successfully.');
    }

    public function reset()
    {
        $defaultSettings = [
            'dashboard.theme' => 'blue',
            'dashboard.show_balance' => '1',
            'dashboard.show_notifications' => '1',
            'dashboard.show_banners' => '1',
            'dashboard.mobile_bottom_nav' => '1',
        ];

        DB::transaction(function () use ($defaultSettings) {
            foreach ($defaultSettings as $key => $value) {
                DashboardDisplaySetting::setValue($key, $value);
            }
        });

        return redirect()
            ->route('admin.dashboard-icons.settings')
            ->with('success', 'Default dashboard settings restored.');
    }
}
