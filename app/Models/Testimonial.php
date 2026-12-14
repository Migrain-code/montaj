<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Testimonial extends Model
{
    /** Panelden elle eklenen yorum. */
    public const SOURCE_ADMIN = 'admin';

    /** Ziyaretçinin sitedeki formdan yazdığı yorum: onaylanana kadar yayınlanmaz. */
    public const SOURCE_SITE = 'site';

    protected $fillable = ['name', 'location', 'service_id', 'comment', 'rating', 'is_active', 'sort_order', 'source', 'contact', 'ip', 'approved_at'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'rating' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Siteden gelmiş, henüz onaylanmamış yorumlar. */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('source', self::SOURCE_SITE)->where('is_active', false)->whereNull('approved_at');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('id');
    }

    public function isPending(): bool
    {
        return $this->source === self::SOURCE_SITE && ! $this->is_active && $this->approved_at === null;
    }

    public function approve(): void
    {
        $this->forceFill(['is_active' => true, 'approved_at' => now()])->save();
    }
}
