<?php

namespace App\Notifications;

/** Montajcıya atanmış iş iptal edildi: adrese gitmesin. */
class QuoteCancelledNotification extends QuoteNotification
{
    protected function title(): string
    {
        return 'İş iptal edildi, gitme';
    }

    protected function icon(): string
    {
        return 'heroicon-o-x-circle';
    }
}
