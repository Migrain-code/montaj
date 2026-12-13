<?php

namespace App\Notifications;

use App\Notifications\Channels\WebPushChannel;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Süper yöneticinin panelden elle yazıp gönderdiği bildirim (duyuru, iş hatırlatması).
 * Diğer bildirimler gibi telefona ve paneldeki zile gider.
 */
class AdminMessageNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public string $title,
        public string $body,
        public string $url,
        public string $senderName,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class, 'database'];
    }

    public function toWebPush(object $notifiable): WebPushMessage
    {
        // Etiket her mesajda farklı: art arda iki duyuru birbirinin yerine geçmesin.
        return new WebPushMessage($this->title, $this->body, $this->url, 'message-'.$this->id);
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return PanelNotification::make()
            ->title($this->title)
            ->body($this->body."\n— ".$this->senderName)
            ->icon('heroicon-o-megaphone')
            ->iconColor('info')
            ->actions([
                Action::make('open')->label('Aç')->button()->url($this->url)->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    /**
     * Bağlantı yalnız bu sitenin bir sayfası olabilir; boşsa panel açılır.
     * "https://dostmontaj.com/admin/x" ve "/admin/x" aynı yere gider.
     */
    public static function normalizeUrl(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return url('/admin');
        }

        $parts = parse_url($value);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (isset($parts['host']) && strtolower(preg_replace('/^www\./', '', $parts['host'])) !== strtolower(preg_replace('/^www\./', '', (string) $host))) {
            return url('/admin');
        }

        $path = '/'.ltrim($parts['path'] ?? '', '/');

        return url($path.(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }
}
