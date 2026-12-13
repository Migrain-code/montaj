<?php

namespace App\Notifications;

/**
 * Kilit ekranında görünecek bildirim.
 *
 * KİŞİSEL VERİ YAZILMAZ: müşteri adı, telefon, adres, mesaj. Telefon başkasının elinde
 * ya da masada açıkken herkes okuyabilir. Ayrıntı panelde, giriş yapınca görülür.
 */
class WebPushMessage
{
    public function __construct(
        public string $title,
        public string $body,
        public string $url,
        public ?string $tag = null,
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return array_filter([
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'tag' => $this->tag,
        ], fn ($value) => $value !== null);
    }
}
