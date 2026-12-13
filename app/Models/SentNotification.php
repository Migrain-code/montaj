<?php

namespace App\Models;

use App\Notifications\AdminMessageNotification;
use App\Notifications\NewQuoteRequestNotification;
use App\Notifications\QuoteAssignedNotification;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Gönderilmiş bir bildirim (kişi başına bir satır): notifications tablosu.
 *
 * Satırı Laravel'in "database" kanalı yazar; okundu bilgisi paneldeki zilden gelir.
 * Telefona ulaşıp ulaşmadığı push_deliveries'te tutulur.
 */
class SentNotification extends DatabaseNotification
{
    public const TYPES = [
        NewQuoteRequestNotification::class => 'Yeni talep',
        QuoteAssignedNotification::class => 'İş atama',
        AdminMessageNotification::class => 'Elle gönderilen',
    ];

    public const TYPE_COLORS = [
        NewQuoteRequestNotification::class => 'warning',
        QuoteAssignedNotification::class => 'info',
        AdminMessageNotification::class => 'primary',
    ];

    protected static function booted(): void
    {
        static::deleted(fn (SentNotification $notification) => PushDelivery::query()
            ->where('notification_id', $notification->getKey())->delete());
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(PushDelivery::class, 'notification_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? class_basename($this->type);
    }

    /** Bildirime dokununca açılan sayfa (zil kaydındaki düğmeden). */
    public function getTargetUrlAttribute(): ?string
    {
        return $this->data['actions'][0]['url'] ?? null;
    }
}
