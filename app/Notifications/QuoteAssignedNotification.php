<?php

namespace App\Notifications;

/** Talep bir montajcıya atandı. Alıcı yalnız o montajcı. */
class QuoteAssignedNotification extends QuoteNotification
{
    protected function title(): string
    {
        return 'Sana yeni iş atandı';
    }

    protected function icon(): string
    {
        return 'heroicon-o-wrench-screwdriver';
    }
}
