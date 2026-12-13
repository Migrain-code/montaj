<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 000008'in 110 karakter sınırına takılmayan ama 110-124 karakterde kalan açıklamalar
 * (ideal aralık 130-155). Her biri sayfanın gerçek alt başlıklarına göre yazıldı.
 *
 * Yalnız açıklaması BOŞ ya da 125 karakterden KISA olan kayıt güncellenir: panelden
 * sonradan yazılmış uzun bir açıklama ezilmez.
 */
return new class extends Migration
{
    private const DESCRIPTIONS =
        [
            'blogs' => [
                'cerkezkoy-gardiroplari-montaji' => "Çerkezköy'de gardırop montajı adım adım: gerekli aletler, parça kontrolü, gövde, kapak ve rafların kurulumu, montaj sonrası kontrol ve sık yapılan hatalar.",
                'cerkezkoy-kitaplik-montaji' => "Çerkezköy'de kitaplık montajı: doğru yeri seçme, malzeme hazırlığı, adım adım kurulum ve kitaplığı duvara sabitleme. Sık hatalar ve montaj sonrası bakım.",
                'cerkezkoy-tv-unitesi-montaji' => "Çerkezköy'de TV ünitesi montajı: ihtiyaç listesi, hazırlık, adım adım kurulum, duvara sabitleme ve montaj sonrası kontroller. Sık hatalar ve çözümleri.",
                'corlu-ikea-montaji' => "Çorlu'da IKEA mobilya montajı: gerekli aletler, parça kontrolü, kılavuza göre adım adım kurulum, sık yapılan hatalar ve montaj sonrası yapılacak kontroller.",
                'corlu-ofis-mobilyasi-montaji-adim-adim-kilavuz' => "Çorlu'da ofis mobilyası montajı adım adım: gerekli malzemeler, kurulum sırası, sık yapılan hatalar, dikkat edilecek noktalar ve usta gerektiren işler.",
                'corlu-sandikli-baza-pistonu-degisimi' => "Çorlu'da sandıklı baza pistonu değişimi: gerekli malzemeler, eski pistonu sökme, yenisini takma, baza kapağını yeniden monte etme ve son kontrol adımları.",
                'corlu-yatak-odasi-montaji' => "Çorlu'da yatak odası montajı: gerekli araçlar, montaj öncesi planlama, takımın adım adım kurulumu, sonrasında oda düzeni ve sık yapılan hatalarla çözümleri.",
                'corlu-yemek-odasi-montaji' => "Çorlu'da yemek odası montajı: gerekli araçlar, takımın adım adım kurulumu, dikkat edilecek noktalar, sık yapılan hatalar ve hangi durumda usta çağırmalı.",
                'gomme-dolap-montaji-adim-adim-rehber' => 'Gömme dolap montajı ve alçıpan duvara dolap asma: hazırlık, doğru dübel ve malzeme seçimi, adım adım kurulum, sık yapılan hatalar ve montaj sonrası kontrol.',
                'saray-ikea-baza-montaji' => "Saray'da IKEA baza montajı: gerekli araçlar, adım adım kurulum, sık karşılaşılan sorunlar ve çözümleri, güvenlik önlemleri ve usta gerektiren durumlar.",
                'saray-ikea-kitaplik-montaji' => "Saray'da IKEA kitaplık montajı adım adım: malzeme listesi, yer seçimi, parça kontrolü, kurulum aşamaları ve kitaplığın devrilmemesi için stabilite kontrolü.",
                'saray-masa-sandalye-montaji-kilavuz' => "Saray'da masa ve sandalye montajı: gerekli malzemeler, masa ve sandalyenin ayrı ayrı kurulum aşamaları, montaj sonrası kontroller ve sık yapılan hatalar.",
                'surgulu-dolap-kapagi-ayari-adim-adim-rehber' => 'Sürgülü dolap kapağı düzgün kaymıyor ya da raydan çıkıyorsa: ray temizliği, vida ayarı, gerekli aletler ve sık karşılaşılan sorunların adım adım çözümü.',
                'tekirdag-cocuk-odasi-montaji-rehber' => "Tekirdağ'da çocuk odası montajı: gerekli malzemeler, montaj öncesi planlama, yatak ve dolap kurulumu, oyun alanı düzeni ve çocuk güvenliği için önlemler.",
            ],
            'services' => [
                'yatak-odasi-montaji' => "Yatak odası montajı: gardırop, karyola, baza, komodin ve şifonyer kurulumu, dolabın duvara sabitlenmesi. Çerkezköy, Kapaklı, Çorlu ve Saray'da net fiyat.",
            ],
            'projects' => [
                'almila-beyaz-genc-odasi-montaji' => "Çerkezköy'de beyaz Almila genç odası takımını kurduk: üç kapaklı gardırop, korkuluklu karyola ve dört çekmeceli şifonyer. Öncesi ve sonrası fotoğraflarıyla.",
            ],
        ];

    /** Sonuna " | Dost Montaj" eklenince 68 karaktere çıkıyordu; Google kesiyordu. */
    private const SARAY_IKEA_TITLE = "Saray'da IKEA Kitaplık Montajı Malzemeleri";

    public function up(): void
    {
        foreach (self::DESCRIPTIONS as $table => $rows) {
            foreach ($rows as $slug => $description) {
                DB::table($table)->where('slug', $slug)
                    ->get(['id', 'meta_description'])
                    ->filter(fn ($row) => mb_strlen(trim((string) $row->meta_description)) < 125)
                    ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update(['meta_description' => $description]));
            }
        }

        $post = DB::table('blogs')->where('slug', 'saray-ikea-montaji')->first(['id', 'title', 'meta_title']);

        if ($post && mb_strlen(trim((string) ($post->meta_title ?: $post->title))) > 45) {
            DB::table('blogs')->where('id', $post->id)->update(['meta_title' => self::SARAY_IKEA_TITLE]);
        }

        Setting::flush();
    }

    public function down(): void {}
};
