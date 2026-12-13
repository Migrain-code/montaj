<?php

namespace App\Services\Ai;

use App\Models\Brand;
use App\Models\District;
use App\Models\Service;
use App\Support\ServiceArea;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * "İşlerimiz" sayfasının anlatımını, panelde girilen başlık ve kısa özete göre yazar.
 *
 * Bilgiyi kullanıcı verir, yapay zekâ yalnız okunur bir metne çevirir: verilmeyen süre,
 * sorun, kişi sayısı gibi ayrıntıları uydurmaz. Sayfa zaten "Bu işte kurulanlar"
 * listesini ve fotoğrafları gösterir; metin onları tekrarlamaz, anlatır.
 */
class ProjectWriter
{
    public function __construct(
        private AiClient $ai,
        private ContentSanitizer $sanitizer,
    ) {}

    /**
     * @param  array{title?: ?string, summary?: ?string, items?: ?array, district_id?: mixed, brand_id?: mixed, service_id?: mixed, completed_at?: mixed, images?: ?array}  $input
     * @return array{body: string, meta_description: string}
     */
    public function write(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $summary = trim((string) ($input['summary'] ?? ''));

        if ($title === '' || $summary === '') {
            throw new RuntimeException('Önce başlığı ve kısa özeti yazın: metin bu bilgilere göre üretilir.');
        }

        $payload = $this->ai->json('project.body', $this->systemPrompt(), $this->userPrompt($title, $summary, $input), [
            'content_type' => 'project',
            'title' => $title,
        ]);

        $body = $this->sanitizer->bodyHtml($payload['body_html'] ?? null);

        if ($this->sanitizer->wordCount($body) < 80) {
            throw new RuntimeException('Yapay zekâ yeterli metin üretmedi, lütfen tekrar deneyin.');
        }

        return [
            'body' => $body,
            'meta_description' => $this->sanitizer->metaDescription($payload['meta_description'] ?? null, $summary),
        ];
    }

    private function systemPrompt(): string
    {
        return implode("\n", [
            'Sen Tekirdağ\'da mobilya montajı yapan bir ekibin tamamladığı işleri sitede anlatan editörsün.',
            ServiceArea::promptLine(),
            'Türkçe, sade, birinci çoğul şahıs ("kurduk", "sabitledik") ve abartısız yazarsın.',
            '',
            'MUTLAK KURALLAR:',
            '- Bu işle ilgili YALNIZ sana verilen bilgileri kullan. Verilmeyen süre, saat, kişi sayısı, kat, fiyat,',
            '  müşteri adı/yorumu, karşılaşılan sorun veya yapılan ek işlem UYDURMA.',
            '- Genel montaj bilgisi ekleyebilirsin (ör. yüksek dolapların duvara sabitlenmesi gerekir) ama bunu',
            '  "bu tür ürünlerde…" diye genel söyle; bu işte yapıldığı verilmediyse yapıldı deme.',
            '- İlçe adları yer adıdır ("Kapaklı" ilçedir, "kapaklı dolap" anlamına gelmez).',
            '- Link, telefon numarası, fiyat yazma. "En iyi", "1 numara" gibi iddialar yok.',
            '',
            'YAPI (220-380 kelime, yalnız <p>, <h2>, <ul>, <li>, <strong> etiketleri):',
            '1. Giriş paragrafı: ne geldi (kutuda mı, taşınmada mı vb. verildiyse), nerede, neler kuruldu.',
            '2. Kurulan her ana ürün için <h2>Ürün adı</h2> ve 1-2 paragraf: verilen ayrıntılar + bu ürünün',
            '   montajında genel olarak dikkat edilen noktalar.',
            '3. Kapanış paragrafı: benzer bir iş için fotoğraf gönderilerek fiyat alınabileceği (kısa, satış dili yok).',
            '',
            'meta_description: 130-155 karakter; ilçe, marka (varsa) ve kurulan ürünleri söyleyen tek-iki cümle.',
            '',
            'Yalnız JSON döndür: {"body_html": "...", "meta_description": "..."}',
        ]);
    }

    private function userPrompt(string $title, string $summary, array $input): string
    {
        $district = filled($input['district_id'] ?? null) ? District::query()->with('province')->find($input['district_id']) : null;
        $brand = filled($input['brand_id'] ?? null) ? Brand::query()->find($input['brand_id']) : null;
        $service = filled($input['service_id'] ?? null) ? Service::query()->find($input['service_id']) : null;
        $items = array_values(array_filter(array_map('trim', (array) ($input['items'] ?? []))));
        $kinds = collect((array) ($input['images'] ?? []))->countBy(fn ($image) => $image['kind'] ?? 'after');

        $date = null;

        if (filled($input['completed_at'] ?? null)) {
            try {
                $date = Carbon::parse($input['completed_at'])->translatedFormat('F Y');
            } catch (\Throwable) {
                $date = null;
            }
        }

        return implode("\n", array_filter([
            'BAŞLIK: '.$title,
            'KISA AÇIKLAMA (işin ayrıntısı, asıl bilgi kaynağın): '.$summary,
            $items ? 'BU İŞTE KURULANLAR: '.implode(', ', $items) : null,
            $district ? 'İLÇE: '.$district->name.($district->province ? ' / '.$district->province->name : '') : null,
            $brand ? 'MARKA: '.$brand->name : null,
            $service ? 'HİZMET: '.$service->title : null,
            $date ? 'TARİH: '.$date : null,
            $kinds->isNotEmpty() ? 'FOTOĞRAF: '.($kinds['before'] ?? 0).' öncesi, '.($kinds['after'] ?? 0).' sonrası (metinde "fotoğraflarda görüldüğü gibi" diyebilirsin)' : null,
        ]));
    }
}
