<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hatırlatma bildirimleri aynı talep için ikinci kez gitmesin diye damgalar.
 * - pending_reminded_at: "talep bekliyor" uyarısı gönderildi.
 * - appointment_reminded_at: montajcıya "bugün işin var" hatırlatması gönderildi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->timestamp('pending_reminded_at')->nullable();
            $table->timestamp('appointment_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->dropColumn(['pending_reminded_at', 'appointment_reminded_at']);
        });
    }
};
