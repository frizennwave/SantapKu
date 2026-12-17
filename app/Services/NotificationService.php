<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationService
{
    public function toUser(int $userId, string $title, string $message, ?int $transactionId = null): Notification
    {
        $notification = Notification::create([
            'user_id' => $userId,
            'transaction_id' => $transactionId,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
        ]);

        if (config('santapku.fcm_enabled')) {
            try {
                // Tanpa queue worker (mis. hosting gratis, QUEUE_CONNECTION=sync): kirim setelah respons
                // agar request tidak menunggu FCM, dan kegagalan FCM tidak menggagalkan request.
                if (config('queue.default') === 'sync') {
                    SendPushNotification::dispatchAfterResponse($notification->id);
                } else {
                    SendPushNotification::dispatch($notification->id);
                }
            } catch (Throwable $e) {
                Log::warning('Gagal menjadwalkan push FCM', ['error' => $e->getMessage()]);
            }
        }

        return $notification;
    }

    public function toAdmins(string $title, string $message, ?int $transactionId = null): void
    {
        User::where('role', 'admin')->pluck('id')->each(
            fn ($id) => $this->toUser($id, $title, $message, $transactionId)
        );
    }
}
