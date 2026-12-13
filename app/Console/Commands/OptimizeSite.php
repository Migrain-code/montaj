<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Paneldeki "Önbellekleri oluştur": Laravel önbellekleri + Filament bileşen önbelleği YOK.
 *
 * Filament'in bileşen önbelleği (bootstrap/cache/filament) menüdeki sayfa ve kaynak
 * listesini tutar. "optimize" bunu yeniden TARAMADAN, bellekteki eski listeden yazar:
 * güncellemeyle gelen yeni menü (ör. Gönderilen Bildirimler) önbellek silinene kadar
 * 404 verir. Komut panelin içinden çalıştığı için taze tarama yapılamaz; bu yüzden
 * önbellek oluşturulduktan sonra silinir ve panel menüyü her istekte dosyalardan bulur.
 * Rota, yapılandırma, görünüm ve ikon önbellekleri kalır.
 */
class OptimizeSite extends Command
{
    protected $signature = 'site:optimize';

    protected $description = 'Önbellekleri oluşturur (Filament menü önbelleği hariç)';

    public function handle(): int
    {
        $status = $this->call('optimize');

        $this->callSilent('filament:clear-cached-components');
        $this->line('Filament menü önbelleği kaldırıldı: yeni sayfalar güncellemeden hemen sonra görünür.');

        return $status;
    }
}
