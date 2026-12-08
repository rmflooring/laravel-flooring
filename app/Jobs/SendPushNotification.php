<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Services\PushNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sends one mobile app push notification to every phone of the given users.
 * Who gets it was already decided by PushNotificationService::notifyUsers().
 */
class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $backoff = 30;

    public function __construct(public array $userIds, public array $payload) {}

    public function handle(PushNotificationService $push): void
    {
        $push->sendNow(PushSubscription::whereIn('user_id', $this->userIds)->get(), $this->payload);
    }
}
