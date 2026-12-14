<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ziyaretçiler siteden yorum yazabilsin: yorum "onay bekliyor" (is_active = false) olarak
 * gelir, panelden onaylanınca yayınlanır. Elle eklenen eski yorumlar "admin" kaynaklı kalır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('testimonials', function (Blueprint $table) {
            $table->string('source', 20)->default('admin')->after('sort_order');
            // Yalnız doğrulama için (yayınlanmaz): müşterinin bıraktığı telefon/e-posta.
            $table->string('contact', 150)->nullable()->after('source');
            $table->string('ip', 45)->nullable()->after('contact');
            $table->timestamp('approved_at')->nullable()->after('ip');
            $table->index(['source', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('testimonials', function (Blueprint $table) {
            $table->dropIndex(['source', 'is_active']);
            $table->dropColumn(['source', 'contact', 'ip', 'approved_at']);
        });
    }
};
