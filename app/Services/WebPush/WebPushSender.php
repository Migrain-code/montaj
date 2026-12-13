<?php

namespace App\Services\WebPush;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tek bir aboneliğe şifreli bildirim gönderir.
 *
 * Push servisi 404 ya da 410 dönerse abonelik artık geçersizdir (tarayıcı izni kaldırdı,
 * uygulama silindi, anahtar değişti): kayıt silinir ki bir daha denenmesin.
 */
class WebPushSender
{
    public const SENT = 'sent';

    public const EXPIRED = 'expired';

    public const FAILED = 'failed';

    public function __construct(private Encryptor $encryptor, private Vapid $vapid) {}

    /** @param  array<string, mixed>  $payload */
    public function send(PushSubscription $subscription, array $payload, string $urgency = 'high'): string
    {
        if (! PushSubscription::isAllowedEndpoint($subscription->endpoint)) {
            $subscription->delete();

            return self::EXPIRED;
        }

        try {
            $body = $this->encryptor->encrypt(
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (string) $subscription->public_key,
                (string) $subscription->auth_token,
            );

            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => $this->vapid->authorization($subscription->endpoint),
                    'Content-Encoding' => 'aes128gcm',
                    'TTL' => (string) config('webpush.ttl'),
                    'Urgency' => $urgency,
                ])
                ->withBody($body, 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (Throwable $e) {
            Log::warning('Anlık bildirim gönderilemedi: '.$e->getMessage(), ['subscription_id' => $subscription->getKey()]);

            return self::FAILED;
        }

        if ($response->successful()) {
            return self::SENT;
        }

        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return self::EXPIRED;
        }

        Log::warning('Anlık bildirim reddedildi', [
            'subscription_id' => $subscription->getKey(),
            'status' => $response->status(),
            'body' => mb_substr($response->body(), 0, 300),
        ]);

        return self::FAILED;
    }
}
