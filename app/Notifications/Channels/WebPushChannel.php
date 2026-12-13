<?php

namespace App\Notifications\Channels;

use App\Models\PushDelivery;
use App\Services\WebPush\WebPushSender;
use Illuminate\Notifications\Notification;

/**
 * Bildirimi alıcının kayıtlı tüm cihazlarına gönderir ve sonucu "Gönderilen Bildirimler"
 * ekranı için yazar. Cihazı yoksa bunu da yazar: kişi bildirimi yalnız zilde görür.
 */
class WebPushChannel
{
    public function __construct(private WebPushSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notifiable, 'pushSubscriptions') || ! method_exists($notification, 'toWebPush')) {
            return;
        }

        $subscriptions = $notifiable->pushSubscriptions()->get();
        $results = collect();

        if ($subscriptions->isNotEmpty()) {
            $payload = $notification->toWebPush($notifiable)->toArray();

            foreach ($subscriptions as $subscription) {
                $results->push($this->sender->send($subscription, $payload));
            }
        }

        if ($notification->id) {
            $counts = $results->countBy();

            PushDelivery::query()->updateOrCreate(['notification_id' => $notification->id], [
                'devices' => $subscriptions->count(),
                'sent' => $counts[WebPushSender::SENT] ?? 0,
                'failed' => $counts[WebPushSender::FAILED] ?? 0,
                'expired' => $counts[WebPushSender::EXPIRED] ?? 0,
            ]);
        }
    }
}
