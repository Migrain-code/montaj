<?php

namespace App\Notifications;

use App\Models\QuoteRequest;

/** Talep "Yeni" durumunda bekliyor, kimse ilgilenmedi. Alıcılar: süper yönetici ve temsilciler. */
class PendingQuoteReminderNotification extends QuoteNotification
{
    /** Dakika gönderim anında sabitlenir: kuyrukta beklese de metin değişmez. */
    public int $minutes;

    public function __construct(QuoteRequest $quote)
    {
        parent::__construct($quote);
        $this->minutes = (int) $quote->created_at->diffInMinutes(now());
    }

    protected function title(): string
    {
        $waited = $this->minutes >= 120
            ? intdiv($this->minutes, 60).' saattir'
            : $this->minutes.' dakikadır';

        return "Talep {$waited} bekliyor";
    }

    protected function icon(): string
    {
        return 'heroicon-o-clock';
    }
}
