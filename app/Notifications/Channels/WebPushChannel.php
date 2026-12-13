<?php

namespace App\Notifications\Channels;

use App\Services\WebPush\WebPushSender;
use Illuminate\Notifications\Notification;

/** Bildirimi alıcının kayıtlı tüm cihazlarına gönderir. Cihazı yoksa hiçbir şey yapmaz. */
class WebPushChannel
{
    public function __construct(private WebPushSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notifiable, 'pushSubscriptions') || ! method_exists($notification, 'toWebPush')) {
            return;
        }

        $subscriptions = $notifiable->pushSubscriptions()->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        $payload = $notification->toWebPush($notifiable)->toArray();

        foreach ($subscriptions as $subscription) {
            $this->sender->send($subscription, $payload);
        }
    }
}
