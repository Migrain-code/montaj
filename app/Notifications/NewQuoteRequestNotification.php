<?php

namespace App\Notifications;

/** Siteden yeni teklif talebi geldi. Alıcılar: User::scopeReceivesNewQuotes. */
class NewQuoteRequestNotification extends QuoteNotification
{
    protected function title(): string
    {
        return 'Yeni teklif talebi';
    }

    protected function icon(): string
    {
        return 'heroicon-o-inbox-arrow-down';
    }
}
