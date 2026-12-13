<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bir bildirimin kişinin telefonlarına ulaşıp ulaşmadığı. "Gönderilen Bildirimler"
 * ekranında gösterilir.
 *
 * notification_id, notifications tablosundaki satırla aynıdır. Yabancı anahtar YOK:
 * anlık bildirim işi zil kaydından önce çalışabilir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('notification_id')->index();
            $table->unsignedSmallInteger('devices')->default(0);
            $table->unsignedSmallInteger('sent')->default(0);
            $table->unsignedSmallInteger('failed')->default(0);
            $table->unsignedSmallInteger('expired')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_deliveries');
    }
};
