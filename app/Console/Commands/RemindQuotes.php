<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\PendingQuoteReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Talep hatırlatmaları (5 dakikada bir, routes/console.php):
 *
 * 1. Bekleyen talep: "Yeni" durumunda 30 dakikadan uzun kalan talep için süper yönetici
 *    ve müşteri temsilcilerine bir kez uyarı. 12 saatten eski talepler için gönderilmez.
 * 2. Randevu: "Randevu Verildi" durumundaki işin tercih edilen günü, sabah 08:00'den
 *    sonra atanmış montajcıya bir kez "Bugün işin var".
 *
 * Saatler İstanbul saatidir. 21:00–08:00 arası hatırlatma gitmez; bekleyenler sabah gider.
 * Her talep damgalanır (pending_reminded_at, appointment_reminded_at): ikinci kez gitmez.
 */
class RemindQuotes extends Command
{
    protected $signature = 'quotes:remind';

    protected $description = 'Bekleyen talepler ve günün randevuları için bildirim gönderir';

    public function handle(): int
    {
        $config = config('webpush.reminders');
        $local = now('Europe/Istanbul');

        if ($local->hour >= $config['quiet_from'] || $local->hour < $config['quiet_until']) {
            $this->line('Sessiz saatler: hatırlatma gönderilmedi.');

            return self::SUCCESS;
        }

        $pending = $this->remindPending($config);
        $appointments = $local->hour >= $config['appointment_hour'] ? $this->remindAppointments($local->toDateString()) : 0;

        $this->info("{$pending} bekleyen talep, {$appointments} randevu hatırlatıldı.");

        return self::SUCCESS;
    }

    private function remindPending(array $config): int
    {
        $quotes = QuoteRequest::query()
            ->where('status', QuoteRequest::STATUS_NEW)
            ->whereNull('pending_reminded_at')
            ->where('created_at', '<=', now()->subMinutes($config['pending_after_minutes']))
            ->where('created_at', '>=', now()->subHours($config['pending_max_age_hours']))
            ->get();

        if ($quotes->isEmpty()) {
            return 0;
        }

        $recipients = User::query()->active()
            ->whereIn('role', [UserRole::SuperAdmin, UserRole::MusteriTemsilcisi])
            ->get();

        foreach ($quotes as $quote) {
            // Önce damga: gönderimde hata olsa bile her 5 dakikada bir tekrar yağmasın.
            $quote->forceFill(['pending_reminded_at' => now()])->saveQuietly();
            Notification::send($recipients, new PendingQuoteReminderNotification($quote));
        }

        return $quotes->count();
    }

    private function remindAppointments(string $today): int
    {
        $startOfToday = now('Europe/Istanbul')->startOfDay()->utc();

        $quotes = QuoteRequest::query()
            ->where('status', QuoteRequest::STATUS_SCHEDULED)
            ->whereNotNull('assigned_to')
            ->whereDate('preferred_date', $today)
            ->where(fn ($q) => $q->whereNull('appointment_reminded_at')->orWhere('appointment_reminded_at', '<', $startOfToday))
            ->with('assignee')
            ->get();

        $sent = 0;

        foreach ($quotes as $quote) {
            $quote->forceFill(['appointment_reminded_at' => now()])->saveQuietly();

            if ($quote->assignee?->is_active) {
                $quote->assignee->notify(new AppointmentReminderNotification($quote));
                $sent++;
            }
        }

        return $sent;
    }
}
