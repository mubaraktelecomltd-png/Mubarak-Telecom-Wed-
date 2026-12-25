<?php

namespace App\Services;

use App\Models\UserFcmToken;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmPushService extends NotificationService
{
    public function sendToAll(string $title, string $body, array $data = []): void
    {
        try {
            $this->broadcastToAllUsers(
                trim($title) !== '' ? trim($title) : 'নতুন নোটিফিকেশন',
                trim($body) !== '' ? trim($body) : 'বিস্তারিত দেখতে অ্যাপ বা প্যানেলে প্রবেশ করুন।',
                $data
            );
        } catch (Throwable $e) {
            Log::warning('FcmPushService sendToAll failed: ' . $e->getMessage());
        }
    }

    public function sendToUser(int $userId, string $title, string $body, array $data = []): void
    {
        $this->notifyUser($userId, $title, $body, $data);
    }

    public function sendToAdmins(string $title, string $body, array $data = []): void
    {
        $this->notifyAdminPush($title, $body, $data);
    }

    public function sendToTokens(array $tokens, string $title, string $body, array $data = []): void
    {
        $this->sendFcmToTokens($tokens, $title, $body, $data);
    }

    public function notifyAdminDriveOrder(array $order): void
    {
        $order['url'] = $order['url'] ?? '/admin/drive-offers';
        $this->notifyAdminUserRequest('drive', $order);
    }

    public function notifyAdminRegularOrder(array $order): void
    {
        $order['url'] = $order['url'] ?? '/admin/regular-offers';
        $this->notifyAdminUserRequest('regular', $order);
    }

    public function notifyAdminRechargeOrder(array $order): void
    {
        $order['url'] = $order['url'] ?? '/admin/recharge-orders';
        $this->notifyAdminUserRequest('recharge', $order);
    }

    public function notifyAdminAddMoneyRequest(array $requestData): void
    {
        $requestData['url'] = $requestData['url'] ?? '/admin/add-money';
        $this->notifyAdminUserRequest('add_money', $requestData);
    }

    public function notifyAdminWithdrawRequest(array $requestData): void
    {
        $requestData['url'] = $requestData['url'] ?? '/admin/withdraws';
        $this->notifyAdminUserRequest('withdraw', $requestData);
    }

    public function sendAdminNotification(string $title, string $body, array $data = []): void
    {
        $url = (string) ($data['url'] ?? '/admin/dashboard');
        $type = (string) ($data['type'] ?? 'admin_alert');
        $this->storeAdminNotification($title, $body, $type, $url, $data);
        $this->notifyAdminPush($title, $body, array_merge($data, ['type' => $type, 'url' => $url]));
    }

    public function deactivateToken(string $token, string $reason = 'Manual disable'): void
    {
        UserFcmToken::where('fcm_token', $token)->first()?->markAsInvalid($reason);
    }
}
