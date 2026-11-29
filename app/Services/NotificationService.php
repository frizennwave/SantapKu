<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Notification;
use App\Models\User;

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
            SendPushNotification::dispatch($notification->id);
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
