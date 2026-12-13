<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Google açıklaması 110 karakterden kısa kalan sayfalara elle yazılmış açıklama (130-155
 * karakter, sayfanın gerçekten anlattığı konulara göre).
 *
 * Yalnız açıklaması BOŞ ya da KISA olan kayıt güncellenir: panelden sonradan yazılmış
 * düzgün bir açıklama ezilmez.
 */
return new class extends Migration
{
    private const DESCRIPTIONS =
        [
            'services' => [
                'ikea-mobilya-montaji' => "IKEA PAX, BESTÅ, KALLAX ve MALM montajı; uzun dolaplar duvara sabitlenir. Çerkezköy, Kapaklı, Çorlu ve Saray'da fotoğraf gönderin, net fiyat alın.",
                'gardirop-montaji' => "Sürgülü, menteşeli ve köşe gardırop montajı; kapak ayarı ve duvara sabitleme dahil. Çerkezköy, Kapaklı, Çorlu ve Saray'da fotoğrafla net fiyat alın.",
                'kitaplik-montaji' => "Kitaplık ve raf ünitesi montajı, devrilmeye karşı duvara sabitleme dahil. Çerkezköy, Kapaklı, Çorlu ve Saray'da hızlı randevu, işe başlamadan net fiyat.",
            ],
            'districts' => [
                'corlu' => "Çorlu'da gardırop, baza, TV ünitesi, IKEA ve ofis mobilyası montajı; taşınmada söküp yeniden kuruyoruz. Fotoğraf gönderin, WhatsApp'tan net fiyat alın.",
                'kapakli' => "Kapaklı'da gardırop, baza, TV ünitesi ve IKEA montajı; taşınmada sökme ve yeniden kurulum. Fotoğraf gönderin, WhatsApp'tan net fiyat ve randevu alın.",
                'saray' => "Saray'da gardırop, yatak odası, TV ünitesi ve ofis mobilyası montajı. Fiyat işe başlamadan belli, randevu günü net. WhatsApp'tan fotoğraf gönderin.",
            ],
            'blog_categories' => [
                'montaj-rehberleri' => 'Gardırop, baza, TV ünitesi ve masa montajını adım adım anlatan rehberler: gerekli aletler, doğru kurulum sırası ve en sık yapılan hatalar.',
                'tasinma' => 'Taşınmada mobilya sökme sırası, parçaları etiketleme, güvenli taşıma ve yeni evde yeniden kurulum: taşınma öncesi ve sonrası için pratik rehberler.',
                'ikea' => 'IKEA PAX, BESTÅ, KALLAX ve MALM kurulumu: parça sistemleri, kılavuzda gözden kaçan adımlar, duvara sabitleme ve sık karşılaşılan sorunların çözümleri.',
                'bakim-ve-onarim' => 'Kapak ayarı, menteşe değişimi, çekmece rayı bakımı ve gevşeyen bağlantılar: mobilyanızın ömrünü uzatan küçük onarımlar için adım adım rehberler.',
                'bolge-rehberi' => "Çerkezköy, Kapaklı, Çorlu ve Saray'da mobilya montajı: randevu, ulaşım, site ve apartman kuralları hakkında ilçe ilçe pratik bilgiler.",
                'ofis-ve-isyeri' => 'Ofis masası, dosya dolabı ve toplantı mobilyası kurulumu, iş yeri taşıma ve toplu montaj: işi aksatmadan ofis kurmak için pratik rehberler.',
            ],
            'blogs' => [
                'kapakli-baza-montaji' => "Kapaklı'da baza montajı adım adım: gerekli malzemeler, kurulum aşamaları, dikkat edilmesi gerekenler ve sık yapılan hatalar. Gerekirse ekibimiz gelsin.",
                'kapakli-masa-sandalye-montaji' => "Kapaklı'da masa ve sandalye montajı: hazırlık, adım adım kurulum, sallanmayı önleyen son kontroller ve sık yapılan hatalar. İsterseniz biz kuralım.",
                'kapakli-tv-unitesi-montaji' => "Kapaklı'da TV ünitesi montajı: gerekli aletler, adım adım kurulum, duvara sabitlemenin önemi, TV ve aksesuarların yerleşimi ve sık yapılan hatalar.",
                'kapakli-gardirop-montaji' => "Kapaklı'da gardırop montajı: dikkat edilecekler, kurulum aşamaları, araç ve malzeme seçimi, sık yapılan hatalar ve profesyonel montajın avantajları.",
                'cerkezkoy-masa-sandalye-montaji' => "Çerkezköy'de masa ve sandalye montajı için gereken aletler ve doğru kullanımı, kurulumda dikkat edilecekler, sık yapılan hatalar ve ne zaman destek almalı.",
                'cerkezkoy-yatak-odasi-montaji' => "Çerkezköy'de yatak odası montajı adım adım: odanın hazırlanması, yatak ve baza, gardırop, komodin kurulumu. Doğru sıra ve gerekli araçlar bu rehberde.",
                'tekirdag-yemek-odasi-montaji' => "Tekirdağ'da yemek odası montajı: takımın parçaları, hazırlık, adım adım kurulum ve son kontroller. Masa, vitrin ve konsolda sık yapılan hatalardan kaçının.",
                'corlu-mobilya-montaji-icin-gerekli-aletler' => 'Mobilya montajında hangi alet ne işe yarar? Tornavida, matkap, alyan ve su terazisinin doğru kullanımı, bakımı ve sık karşılaşılan sorunların çözümleri.',
                'saray-ikea-montaji' => "Saray'da IKEA kitaplık montajı: gerekli alet ve malzemeler, doğru yerin seçimi, adım adım kurulum ve sık karşılaşılan sorunların çözümleri.",
                'kapakli-mobilya-sokme-takma' => "Kapaklı'da taşınırken mobilya sökme ve takma: gerekli araçlar, adım adım söküm, kapaklı dolapların güvenli taşınması ve yeni adreste yeniden kurulum.",
                'corlu-gardirop-montaji' => "Çorlu'da gardırop montajı adım adım: gerekli araçlar, parçaların hazırlığı, kapak mekanizmasının kurulumu ve sık yapılan hatalar. Gerekirse biz kuralım.",
                'cerkezkoy-ofis-mobilyasi-montaji' => "Çerkezköy'de ofis mobilyası sökme ve montajı: söküm öncesi hazırlık, taşınmada dikkat edilecekler, yeni ofiste kurulum, yerleşim ve son kontroller.",
                'yatak-odasi-takimi-montaj-sirasi' => 'Yatak odası takımı hangi sırayla kurulur? Gardırop, baza, başlık, komodin ve şifonyer için doğru montaj sırası, hazırlık ve sık yapılan hatalar.',
                'ofis-mobilyasi-montaji' => 'Ofis mobilyası montajında ön hazırlık, doğru alet seçimi, güvenlik önlemleri, parça kontrolü ve montaj sonrası kontroller: ofisi aksatmadan kurun.',
                'kapakli-kitaplik-devrilme-riski-nasil-onlenir' => 'Kapaklı kitaplık neden devrilir, nasıl önlenir? Duvara sabitleme, duvara uygun dübel seçimi ve yükün doğru dağılımıyla kitaplığınızı güvenle kullanın.',
                'tasinma-oncesi-oda-hazirligi-mobilya-sokme-sureci' => 'Taşınma öncesi oda hazırlığı: eşyaları etiketleme, zemini koruma ve mobilyaları doğru sırayla sökme. Taşınma gününü kolaylaştıran adım adım rehber.',
                'cerkezkoy-baza-montaji' => "Çerkezköy'de baza montajı adım adım: kutunun açılması, parçaların yerleştirilmesi, gerekli aletler ve montaj aşamaları. Kendiniz kurun ya da bize bırakın.",
                'corlu-tv-unitesi-montaji' => "Çorlu'da TV ünitesi montajı: ünite alırken dikkat edilecekler, gerekli aletler, montaj sonrası kontroller, sık sorunlar ve montaj hizmetinin nasıl alındığı.",
                'mentese-degisimi-adim-adim-rehber' => 'Dolap menteşesi nasıl değiştirilir? Gerekli malzemeler, eski menteşeyi çıkarma, yenisini takma ve kapak ayarı. Sık yapılan hatalar ve çözümleri.',
                'saray-ikea-gardiroplari-montaji' => "Saray'da IKEA gardırop montajı: gerekli araçlar, alanın hazırlanması, parça kontrolü ve adım adım kurulum. Uzun gardırobu duvara sabitlemeyi unutmayın.",
                'ofis-tasima-kontrol-listesi' => 'Ofis taşıma kontrol listesi: taşınma öncesi hazırlık, gerekli malzemeler, eşyaların sınıflandırılması, taşınma günü yapılacaklar ve yeni ofis düzeni.',
                'corlu-baza-montaji' => "Çorlu'da baza montajı: gerekli araçlar, oda hazırlığı, adım adım kurulum ve dikkat edilmesi gerekenler. Sandıklı bazayı güvenle kurmak için rehber.",
                'tasinmada-mobilya-sokme-sirasi' => 'Taşınmada mobilyalar hangi sırayla sökülür? Hazırlık, adım adım söküm, vida ve parçaları kaybetmeme yolları, sık yapılan hatalar ve profesyonel destek.',
                'saray-ofis-mobilyasi-montaji' => "Saray'da ofis mobilyası montajı: mobilya seçimi ve hazırlık, oda düzeni, adım adım kurulum ve son kontroller. Sık yapılan hatalardan nasıl kaçınılır?",
                'mobilya-duvara-nasil-sabitlenir' => 'Mobilya duvara nasıl sabitlenir? Hangi mobilyalar sabitlenmeli, duvar tipine göre dübel seçimi, gerekli araçlar ve adım adım güvenli sabitleme.',
            ],
            'projects' => [
                'almila-genc-odasi-montaji' => "Çerkezköy'de kutularda gelen Almila genç odası takımını kurduk: aynalı gardırop, kitaplık ve bazalı karyola. Öncesi ve sonrası fotoğraflarıyla.",
                'asra-kitaplik-montaji' => "Çerkezköy'de Asra kitaplık montajı: üstte açık raflar, altta dört kapaklı dolap. Kutudan çıkan kitaplığın kurulumu, öncesi ve sonrası fotoğraflarıyla.",
            ],
        ];

    public function up(): void
    {
        $tekirdag = DB::table('provinces')->where('slug', 'tekirdag')->value('id');

        foreach (self::DESCRIPTIONS as $table => $rows) {
            foreach ($rows as $slug => $description) {
                $query = DB::table($table)->where('slug', $slug);

                if ($table === 'districts') {
                    $query->where('province_id', $tekirdag);
                }

                $query->get(['id', 'meta_description'])
                    ->filter(fn ($row) => mb_strlen(trim((string) $row->meta_description)) < 110)
                    ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update(['meta_description' => $description]));
            }
        }

        // Başlık 60 karakteri aşıyordu (Google kesiyordu).
        $post = DB::table('blogs')->where('slug', 'saray-ikea-montaji')->first(['id', 'title', 'meta_title']);

        if ($post && mb_strlen((string) ($post->meta_title ?: $post->title)) > 55) {
            DB::table('blogs')->where('id', $post->id)->update(['meta_title' => "Saray'da IKEA Kitaplık Montajı: Gerekli Malzemeler"]);
        }

        Setting::flush();
    }

    public function down(): void {}
};
