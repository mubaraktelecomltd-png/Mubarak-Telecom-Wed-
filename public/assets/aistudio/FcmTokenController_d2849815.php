<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user('web') ?? $request->user();
        if ($user === null) {
            return response()->json([
                'status'  => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($request->has('platform')) {
            $request->merge([
                'platform' => strtolower(trim((string) $request->input('platform'))),
            ]);
        }

        $validated = $request->validate([
            'fcm_token'   => ['required', 'string', 'min:20', 'max:512'],
            'platform'    => ['nullable', 'string', 'in:android,ios,web'],
            'device_id'   => ['nullable', 'string', 'max:191'],
            'device_name' => ['nullable', 'string', 'max:191'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ]);

        $userId     = (int) $user->id;
        $token      = trim($validated['fcm_token']);
        $platform   = $validated['platform'] ?: 'android';
        $deviceId   = $this->nullableTrim($validated['device_id'] ?? null);
        $deviceName = $this->nullableTrim($validated['device_name'] ?? null);
        $appVersion = $this->nullableTrim($validated['app_version'] ?? null);
        $now        = now();

        try {
            DB::transaction(function () use (
                $userId,
                $token,
                $platform,
                $deviceId,
                $deviceName,
                $appVersion,
                $now
            ): void {
                // একই ইউজারের একই ডিভাইসের পুরোনো ভিন্ন টোকেন নিষ্ক্রিয় করুন
                if ($deviceId !== null) {
                    DB::table('fcm_tokens')
                        ->where('user_id', $userId)
                        ->where('device_id', $deviceId)
                        ->where('fcm_token', '<>', $token)
                        ->where('is_active', 1)
                        ->update([
                            'is_active'  => 0,
                            'updated_at' => $now,
                        ]);
                }

                // fcm_tokens_token_unique ইনডেক্স অনুযায়ী নিরাপদ upsert
                DB::table('fcm_tokens')->upsert(
                    [[
                        'user_id'      => $userId,
                        'fcm_token'    => $token,
                        'platform'     => $platform,
                        'device_id'    => $deviceId,
                        'device_name'  => $deviceName,
                        'app_version'  => $appVersion,
                        'is_active'    => 1,
                        'last_error'   => null,
                        'last_used_at' => $now,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]],
                    ['fcm_token'],
                    [
                        'user_id',
                        'platform',
                        'device_id',
                        'device_name',
                        'app_version',
                        'is_active',
                        'last_error',
                        'last_used_at',
                        'updated_at',
                    ]
                );
            });

            return response()->json([
                'status'  => true,
                'message' => 'FCM token saved successfully.',
            ]);
        } catch (Throwable $e) {
            Log::error('FCM token save failed', [
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => false,
                'message' => 'Failed to save FCM token.',
            ], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user('web') ?? $request->user();
        if ($user === null) {
            return response()->json([
                'status'  => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'min:20', 'max:512'],
        ]);

        $userId = (int) $user->id;
        $token  = trim($validated['fcm_token']);

        try {
            DB::table('fcm_tokens')
                ->where('user_id', $userId)
                ->where('fcm_token', $token)
                ->update([
                    'is_active'  => 0,
                    'updated_at' => now(),
                ]);

            return response()->json([
                'status'  => true,
                'message' => 'FCM token deactivated.',
            ]);
        } catch (Throwable $e) {
            Log::error('FCM token deactivate failed', [
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => false,
                'message' => 'Failed to deactivate FCM token.',
            ], 500);
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }
}