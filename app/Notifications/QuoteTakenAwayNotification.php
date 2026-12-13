<?php

namespace App\Notifications;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;

/**
 * İş montajcıdan alındı: başkasına atandı ya da ataması kaldırıldı.
 *
 * Bildirime dokununca talebin kendisi DEĞİL liste açılır: montajcı artık o talebi
 * göremez, talep adresi ona 403 verir.
 */
class QuoteTakenAwayNotification extends QuoteNotification
{
    protected function title(): string
    {
        return $this->quote->assigned_to ? 'Bu iş başkasına verildi' : 'Bu iş senden alındı';
    }

    protected function icon(): string
    {
        return 'heroicon-o-arrow-uturn-left';
    }

    protected function url(): string
    {
        return QuoteRequestResource::getUrl('index', panel: 'admin');
    }
}
