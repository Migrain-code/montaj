<?php

namespace App\Observers;

use App\Models\QuoteRequest;
use App\Models\User;
use App\Notifications\QuoteAssignedNotification;
use App\Notifications\QuoteCancelledNotification;
use App\Notifications\QuoteTakenAwayNotification;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Talebin montajcısını ilgilendiren değişiklikler (listeden "Ata", düzenleme formu,
 * toplu atama) montajcıya bildirilir:
 *
 * - İş atandı → yeni montajcıya "Sana yeni iş atandı".
 * - İş başkasına verildi ya da ataması kaldırıldı → ESKİ montajcıya "Bu iş başkasına verildi".
 * - Atanmış iş iptal edildi → montajcıya "İş iptal edildi, gitme".
 *
 * Yalnız ilgili alan DEĞİŞTİĞİNDE gönderilir: not ya da başka alan güncellenince ikinci
 * kez gitmez. Değişikliği yapan kişinin kendisine gitmez.
 */
class QuoteAssignmentObserver implements ShouldHandleEventsAfterCommit
{
    public function updated(QuoteRequest $quote): void
    {
        // İşlem bittikten sonra çalışıyoruz: eski değerler getPrevious()'ta.
        $previous = $quote->getPrevious();
        $cancelledNow = $quote->wasChanged('status') && $quote->status === QuoteRequest::STATUS_CANCELLED;
        $closed = in_array($quote->status, [QuoteRequest::STATUS_COMPLETED, QuoteRequest::STATUS_CANCELLED], true);

        if ($quote->wasChanged('assigned_to')) {
            $oldInstallerId = $previous['assigned_to'] ?? null;

            if ($oldInstallerId !== null) {
                match (true) {
                    // İptal edilip aynı anda başkasına verildiyse eski montajcı için asıl haber iptaldir.
                    $cancelledNow => $this->notify((int) $oldInstallerId, new QuoteCancelledNotification($quote)),
                    // Bitmiş işin atamasının değişmesi montajcıyı ilgilendirmez.
                    $quote->status === QuoteRequest::STATUS_COMPLETED => null,
                    default => $this->notify((int) $oldInstallerId, new QuoteTakenAwayNotification($quote)),
                };
            }

            if ($quote->assigned_to !== null && ! $closed) {
                $this->notify((int) $quote->assigned_to, new QuoteAssignedNotification($quote));
            }

            // Aynı kayıtta hem yeniden atanıp hem iptal edildiyse yeni montajcıya iş hiç
            // atanmamış sayılır; iptal bildirimi ayrıca gitmez.
            return;
        }

        if ($cancelledNow && $quote->assigned_to !== null) {
            $this->notify((int) $quote->assigned_to, new QuoteCancelledNotification($quote));
        }
    }

    private function notify(int $userId, object $notification): void
    {
        $user = User::query()->active()->find($userId);

        if ($user === null || $user->is(auth()->user())) {
            return;
        }

        $user->notify($notification);
    }
}
