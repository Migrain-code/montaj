<?php

namespace App\Observers;

use App\Models\QuoteRequest;
use App\Models\User;
use App\Notifications\QuoteAssignedNotification;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Talep bir montajcıya atanınca (listeden "Ata" ya da düzenleme formundan) montajcıya
 * bildirim gider. Montajcı talebi ancak atanınca görebildiği için bildirim şarttır.
 *
 * Yalnız atanan kişi DEĞİŞTİĞİNDE gönderilir: aynı talebin notu ya da durumu
 * güncellenince ikinci kez gitmez. Kendine atayana gitmez.
 */
class QuoteAssignmentObserver implements ShouldHandleEventsAfterCommit
{
    public function updated(QuoteRequest $quote): void
    {
        if (! $quote->wasChanged('assigned_to') || $quote->assigned_to === null) {
            return;
        }

        if (in_array($quote->status, [QuoteRequest::STATUS_COMPLETED, QuoteRequest::STATUS_CANCELLED], true)) {
            return;
        }

        $installer = User::query()->active()->find($quote->assigned_to);

        if ($installer === null || $installer->is(auth()->user())) {
            return;
        }

        $installer->notify(new QuoteAssignedNotification($quote));
    }
}
