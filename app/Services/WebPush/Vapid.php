<?php

namespace App\Services\WebPush;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * VAPID (RFC 8292): sunucunun push servisine kendini tanıtması.
 *
 * Anahtarlar .env'deki VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY'den okunur. Boşsa bir kez
 * üretilip özel diske yazılır; böylece kurulum için .env düzenlemek gerekmez. Biçim
 * laravel-notification-channels/webpush ile aynıdır (base64url, 65 + 32 bayt).
 */
class Vapid
{
    public const FILE = 'webpush-vapid.json';

    /** @var array{publicKey: string, privateKey: string}|null */
    private ?array $keys = null;

    public function publicKey(): string
    {
        return $this->keys()['publicKey'];
    }

    /** Anahtarlar .env'den mi geliyor, otomatik üretilen dosyadan mı? Panelde gösterilir. */
    public function source(): string
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key')) ? 'env' : 'file';
    }

    /** Push isteğinin Authorization başlığı. */
    public function authorization(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $keys = $this->keys();

        $header = Base64Url::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = Base64Url::encode(json_encode([
            'aud' => $parts['scheme'].'://'.$parts['host'],
            'exp' => time() + 12 * 3600,
            'sub' => $this->subject(),
        ], JSON_UNESCAPED_SLASHES));

        $private = P256::privateKey(Base64Url::decode($keys['privateKey']), Base64Url::decode($keys['publicKey']));
        $signature = Base64Url::encode(P256::signEs256($header.'.'.$claims, $private));

        return 'vapid t='.$header.'.'.$claims.'.'.$signature.', k='.$keys['publicKey'];
    }

    /** @return array{publicKey: string, privateKey: string} */
    public static function generate(): array
    {
        $pair = P256::generate();

        return ['publicKey' => Base64Url::encode($pair['public']), 'privateKey' => Base64Url::encode($pair['private'])];
    }

    private function subject(): string
    {
        $subject = (string) config('webpush.vapid.subject');

        if ($subject === '') {
            return rtrim((string) config('app.url'), '/');
        }

        return str_starts_with($subject, 'https://') || str_starts_with($subject, 'mailto:') ? $subject : 'mailto:'.$subject;
    }

    /** @return array{publicKey: string, privateKey: string} */
    private function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }

        if ($this->source() === 'env') {
            return $this->keys = [
                'publicKey' => (string) config('webpush.vapid.public_key'),
                'privateKey' => (string) config('webpush.vapid.private_key'),
            ];
        }

        $disk = Storage::disk('local');
        $stored = json_decode((string) $disk->get(self::FILE), true);

        if (! is_array($stored) || blank($stored['publicKey'] ?? null) || blank($stored['privateKey'] ?? null)) {
            $stored = self::generate();

            if (! $disk->put(self::FILE, json_encode($stored, JSON_PRETTY_PRINT))) {
                throw new RuntimeException('VAPID anahtarları kaydedilemedi: storage/app/private yazılabilir olmalı.');
            }
        }

        return $this->keys = $stored;
    }
}
