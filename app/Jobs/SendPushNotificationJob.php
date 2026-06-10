<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(
        protected $notification,
        protected $notify = null)
    {
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        if ($this->notify) {
            foreach ($this->notify as $user) {
                $driverId = $user->user?->id;
                $tripId = $this->notification['ride_request_id'] ?? null;
                $fcmToken = $user->user?->fcm_token;
                $maskedToken = $fcmToken
                    ? (strlen($fcmToken) > 18
                        ? substr($fcmToken, 0, 12) . '...' . substr($fcmToken, -6)
                        : $fcmToken)
                    : null;

                if ($user->user?->is_active && !empty($fcmToken)) {
                    \Illuminate\Support\Facades\Log::info('[DISPATCH_TRACE][BEFORE_FCM_SEND]', [
                        'trip_id' => $tripId,
                        'driver_id' => $driverId,
                        'has_fcm_token' => true,
                        'fcm_token_masked' => $maskedToken,
                        'action' => $this->notification['action'] ?? null,
                        'status' => $this->notification['status'] ?? null,
                    ]);

                    sendDeviceNotification(
                        fcm_token: $fcmToken,
                        title: translate(key: $this->notification['title'], locale: $user->user?->current_language_key),
                        description: translate(key: $this->notification['description'], replace: $this->notification['replace'] ?? [], locale: $user->user?->current_language_key),
                        status: $this->notification['status'],
                        image: $this->notification['image']?? null,
                        ride_request_id: $this->notification['ride_request_id'] ?? null,
                        type: $this->notification['type'] ?? null,
                        notification_type: $this->notification['notification_type'] ?? null,
                        action: $this->notification['action']?? null,
                        user_id: $user->user->id ?? null,
                    );
                } else {
                    \Illuminate\Support\Facades\Log::info('[DISPATCH_TRACE][FCM_SKIPPED]', [
                        'trip_id' => $tripId,
                        'driver_id' => $driverId,
                        'is_active' => (bool)($user->user?->is_active),
                        'has_fcm_token' => !empty($fcmToken),
                    ]);
                }
            }
        }
        else {
            foreach ($this->notification['user'] as $user) {
                sendDeviceNotification(
                    fcm_token: $user['fcm_token'],
                    title: translate(key: $this->notification['title']),
                    description: translate(key: $this->notification['description']),
                    status: $this->notification['status'],
                    image: $this->notification['image']?? null,
                    ride_request_id: $this->notification['ride_request_id'] ?? null,
                    type: $this->notification['type'] ?? null,
                    notification_type: $this->notification['notification_type'] ?? null,
                    action: $this->notification['action']?? null,
                    user_id: $user['user_id']?? null,
                );
            }
        }

    }
}
