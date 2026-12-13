<?php

namespace App\Models\Concerns;

use App\Models\PushSubscription;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Yöntem adları laravel-notification-channels/webpush'taki HasPushSubscriptions ile aynı.
 */
trait HasPushSubscriptions
{
    public function pushSubscriptions(): MorphMany
    {
        return $this->morphMany(PushSubscription::class, 'subscribable');
    }

    /**
     * Aboneliği kaydeder. Aynı tarayıcıda başka bir kullanıcı oturum açıp bildirimleri
     * açtıysa abonelik ona geçer: o cihaz artık o kişinindir.
     */
    public function updatePushSubscription(string $endpoint, ?string $key = null, ?string $token = null, ?string $contentEncoding = null, ?string $userAgent = null): PushSubscription
    {
        $subscription = PushSubscription::query()->firstOrNew(['endpoint' => $endpoint]);

        $subscription->fill([
            'public_key' => $key,
            'auth_token' => $token,
            'content_encoding' => $contentEncoding ?: 'aes128gcm',
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : $subscription->user_agent,
        ]);
        $subscription->subscribable()->associate($this);
        $subscription->save();

        return $subscription;
    }

    /** Yalnız KENDİ aboneliğini siler; başkasının adresini bilse bile dokunamaz. */
    public function deletePushSubscription(string $endpoint): void
    {
        $this->pushSubscriptions()->where('endpoint', $endpoint)->delete();
    }

    public function routeNotificationForWebPush()
    {
        return $this->pushSubscriptions;
    }
}
