<?php

namespace App\Notifications;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use App\Notifications\Channels\WebPushChannel;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Teklif talebiyle ilgili bildirimlerin ortak yanı.
 *
 * İki kanala gider: telefona/bilgisayara anlık bildirim ve paneldeki zil listesi.
 * Her zaman kuyrukta ve veritabanı işlemi bittikten sonra gönderilir; formu dolduran
 * müşteri push servisinin yanıtını beklemez.
 */
abstract class QuoteNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Talep, iş kuyruktan çıkmadan silindiyse bildirim sessizce düşer. */
    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    public function __construct(public QuoteRequest $quote)
    {
        $this->afterCommit();
    }

    abstract protected function title(): string;

    abstract protected function icon(): string;

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class, 'database'];
    }

    public function toWebPush(object $notifiable): WebPushMessage
    {
        return new WebPushMessage($this->title(), $this->summary(), $this->url(), 'quote-'.$this->quote->getKey());
    }

    /** @return array<string, mixed> Filament zil listesinin beklediği biçim. */
    public function toDatabase(object $notifiable): array
    {
        return PanelNotification::make()
            ->title($this->title())
            ->body($this->summary())
            ->icon($this->icon())
            ->iconColor('warning')
            ->actions([
                Action::make('open')->label('Talebi aç')->button()->url($this->url())->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    /** "Gardırop Montajı · Çerkezköy / Tekirdağ": müşterinin adı, telefonu, mesajı YOK. */
    protected function summary(): string
    {
        $quote = $this->quote->loadMissing(['service', 'district', 'province']);

        $what = $quote->service?->title ?? ($quote->source === 'contact' ? 'İletişim formu mesajı' : 'Hizmet seçilmedi');

        return collect([$what, $quote->location_label])->filter()->implode(' · ');
    }

    protected function url(): string
    {
        return QuoteRequestResource::getUrl('view', ['record' => $this->quote], panel: 'admin');
    }
}
