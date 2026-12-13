<?php

namespace App\Notifications;

/** Randevu günü sabahı montajcıya: bugün bu işe gideceksin. */
class AppointmentReminderNotification extends QuoteNotification
{
    protected function title(): string
    {
        return 'Bugün işin var';
    }

    protected function icon(): string
    {
        return 'heroicon-o-calendar-days';
    }
}
