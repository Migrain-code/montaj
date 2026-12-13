<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anlık bildirim abonelikleri. Sütun adları laravel-notification-channels/webpush ile
 * aynıdır (çok biçimli "subscribable"); yalnız hangi cihaz olduğunu göstermek için
 * user_agent eklendi.
 *
 * Sunucudaki MySQL'de bir indeks en fazla 1000 bayt olabilir (utf8mb4'te karakter başına
 * 4 bayt). Bu yüzden:
 * - subscribable_type 100 karakter (morphs() 255 ile 1028 bayt ediyordu),
 * - endpoint ASCII: adres yalnız URL karakterlerinden oluşur; 500 karakter = 500 bayt.
 */
return new class extends Migration
{
    public function up(): void
    {
        // İlk deneme indeks hatasıyla yarıda kalıp boş tablo bırakmıştı.
        Schema::dropIfExists('push_subscriptions');

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('subscribable_type', 100);
            $table->unsignedBigInteger('subscribable_id');
            $endpoint = $table->string('endpoint', 500);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $endpoint->charset('ascii')->collation('ascii_bin');
            }
            $endpoint->unique();
            $table->string('public_key')->nullable();
            $table->string('auth_token')->nullable();
            $table->string('content_encoding')->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['subscribable_type', 'subscribable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
