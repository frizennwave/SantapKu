<?php

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Models\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\MessagingException;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;
use Kreait\Laravel\Firebase\Facades\Firebase;

class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public bool $afterCommit = true;

    public int $tries = 1;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $notificationId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $notification = Notification::with('transaction:id,order_code')->find($this->notificationId);
        if (! $notification) {
            return;
        }

        $tokens = DeviceToken::where('user_id', $notification->user_id)->pluck('token');
        if ($tokens->isEmpty()) {
            return;
        }

        $body = $notification->transaction
            ? "Pesanan {$notification->transaction->order_code}"
            : 'Ketuk untuk melihat detail';

        $messaging = Firebase::messaging();

        foreach ($tokens as $token) {
            $message = CloudMessage::withTarget('token', $token)
                ->withNotification(FcmNotification::create($notification->title, $body))
                ->withData([
                    'notification_id' => (string) $notification->id,
                    'transaction_id' => (string) ($notification->transaction_id ?? ''),
                ]);

            try {
                $messaging->send($message);
            } catch (NotFound|InvalidMessage) {
                DeviceToken::where('token', $token)->delete();
            } catch (MessagingException $e) {
                Log::warning('Gagal mengirim FCM', ['notification_id' => $notification->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
