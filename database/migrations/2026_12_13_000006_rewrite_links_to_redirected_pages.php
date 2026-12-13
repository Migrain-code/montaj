<?php

use App\Services\InternalLink\StoredLinkRewriter;
use Illuminate\Database\Migrations\Migration;

/**
 * Adresi değişmiş ve birleştirilmiş sayfalara giden kayıtlı iç linkler yeni adrese çevrilir
 * (önceden 301'den geçiyorlardı). Sonraki değişikliklerde gözlemci ve birleştirici yapar.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(StoredLinkRewriter::class)->rewriteAll();
    }

    public function down(): void {}
};
