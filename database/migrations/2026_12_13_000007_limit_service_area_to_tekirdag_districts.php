<?php

use App\Models\Setting;
use App\Support\ServiceArea;
use Illuminate\Database\Migrations\Migration;

/**
 * Hizmet bölgesi yalnız Tekirdağ ilçeleri (Çerkezköy, Kapaklı, Çorlu, Saray): kayıtlı
 * metinlerdeki "Tekirdağ, Edirne ve Kırklareli" ifadeleri ekleriyle birlikte düzeltilir.
 * Edirne ve Kırklareli'nin kendi (kapalı) sayfalarına dokunulmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        ServiceArea::rewriteLegacy();
        Setting::flush();
    }

    public function down(): void {}
};
