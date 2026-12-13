<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Bir cihazın (tarayıcının) anlık bildirim aboneliği.
 *
 * endpoint push servisindeki adrestir ve gizli sayılır: bilen herkes o cihaza (şifresiz
 * değil ama) istek gönderebilir. Panelde yalnız sahibine, kısaltılmış gösterilir.
 */
class PushSubscription extends Model
{
    protected $fillable = ['endpoint', 'public_key', 'auth_token', 'content_encoding', 'user_agent'];

    protected $hidden = ['endpoint', 'public_key', 'auth_token'];

    public function subscribable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Adres yalnız bilinen push servislerinden biri olabilir (SSRF koruması). */
    public static function isAllowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? null) !== 'https' || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach (config('webpush.allowed_hosts') as $allowed) {
            if (str_starts_with($allowed, '*.') ? str_ends_with($host, substr($allowed, 1)) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }

    /** "iPhone · Safari" gibi kısa cihaz adı. */
    public function getDeviceLabelAttribute(): string
    {
        $ua = (string) $this->user_agent;

        $device = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Cihaz',
        };

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari',
            default => null,
        };

        return $browser ? $device.' · '.$browser : $device;
    }
}
