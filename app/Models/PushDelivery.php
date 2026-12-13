<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bir bildirimin, bir kişinin cihazlarına gönderim sonucu. */
class PushDelivery extends Model
{
    protected $fillable = ['notification_id', 'devices', 'sent', 'failed', 'expired'];

    protected function casts(): array
    {
        return ['devices' => 'integer', 'sent' => 'integer', 'failed' => 'integer', 'expired' => 'integer'];
    }

    /** Listede gösterilecek kısa durum. */
    public function getLabelAttribute(): string
    {
        return match (true) {
            $this->devices === 0 => 'Cihazı yok',
            $this->sent === $this->devices => $this->devices === 1 ? 'İletildi' : "İletildi ({$this->sent} cihaz)",
            $this->sent > 0 => "Kısmen ({$this->sent}/{$this->devices})",
            default => 'İletilemedi',
        };
    }

    public function getColorAttribute(): string
    {
        return match (true) {
            $this->devices === 0 => 'gray',
            $this->sent === $this->devices => 'success',
            $this->sent > 0 => 'warning',
            default => 'danger',
        };
    }
}
