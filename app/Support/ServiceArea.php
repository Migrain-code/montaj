<?php

namespace App\Support;

use App\Models\District;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hizmet bölgesi: Tekirdağ'ın açık ilçeleri (Çerkezköy, Kapaklı, Çorlu, Saray).
 *
 * Eski metinler "Tekirdağ, Edirne ve Kırklareli" diyordu; o illerin sayfası kapalı.
 * Yapay zekâ komutları bölgeyi buradan alır, eski kayıtlı metinler {@see rewriteLegacy()}
 * ile bir kez düzeltilir.
 */
class ServiceArea
{
    /** Kayıtlı metinlerde kullanılan sabit ifade (son ilçe "Saray": ekler buna göre). */
    public const TEXT = 'Çerkezköy, Kapaklı, Çorlu ve Saray';

    /** Yapay zekâya verilecek bölge satırı: panelde açık olan ilçelerden üretilir. */
    public static function promptLine(): string
    {
        $districts = static::districts();

        return 'HİZMET BÖLGESİ: yalnız Tekirdağ ilçeleri'.($districts->isEmpty() ? '' : ': '.$districts->implode(', ')).'. '
            .'Edirne, Kırklareli veya başka il/ilçeye hizmet verildiğini yazma.';
    }

    /** @return Collection<int, string> */
    public static function districts(): Collection
    {
        return District::query()->where('is_active', true)
            ->whereHas('province', fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')->orderBy('name')
            ->pluck('name');
    }

    /** "Tekirdağ, Edirne ve Kırklareli'nde" → "Çerkezköy, Kapaklı, Çorlu ve Saray'da" (ekleriyle). */
    public static function fixText(string $text, bool $title = false): string
    {
        if (! preg_match('/Edirne|Kırklareli/u', $text)) {
            return $text;
        }

        $a = "(?:['’]|&\#0?39;|&apos;|&rsquo;)";
        $core = 'Tekirdağ\s*,\s*Edirne\s*(,|\s+ve|\s+veya)\s+Kırklareli';

        $rules = [
            // İç link motoru "Tekirdağ" kelimesini bağlamış olabilir: bağlantı kalkar, motor
            // sonraki turda uygun yere yeniden ekler.
            '/<a\b[^>]*>\s*(Tekirdağ)\s*<\/a>(?=\s*,\s*Edirne)/u' => '$1',
            // SSS: "Çorlu, …, Lüleburgaz, Edirne merkez ve Keşan başta olmak üzere Trakya'nın tamamına ulaşıyoruz."
            '/\s*[^.<>]*(?:Lüleburgaz|Keşan|Edirne merkez)[^.<>]*başta olmak üzere[^.<>]*\./u' => " Adresiniz bu ilçelerin dışındaysa WhatsApp'tan yazın; gelip gelemeyeceğimizi hemen söyleyelim.",
            '/Tekirdağ\s*·\s*Edirne\s*·\s*Kırklareli/u' => 'Çerkezköy · Kapaklı · Çorlu · Saray',
            // "… Kırklareli'nin tüm ilçelerinde" → "Tekirdağ'ın Çerkezköy, … ve Saray ilçelerinde"
            "/{$core}{$a}nin\s+(?:tüm\s+|bütün\s+)?(hizmet\s+verdiğimiz\s+)?ilçeler(i|ine|inde|inin)\b/u" => "Tekirdağ'ın \$2".self::TEXT.' ilçeler$3',
            "/{$core}\s+ve\s+tüm\s+Trakya/u" => self::TEXT,
        ];

        foreach ($rules as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        // Başlıkta kısa olsun: "Montajı | Tekirdağ, Edirne, Kırklareli" → "Montajı | Tekirdağ".
        if ($title) {
            $text = preg_replace("/{$core}/u", 'Tekirdağ', $text) ?? $text;
        }

        // Eki Saray'a uydur: 'nde → 'da, 'ne → 'a, 'nin → 'ın, 'den → 'dan.
        $suffixes = ['ndeki' => "'daki", 'deki' => "'daki", 'nden' => "'dan", 'den' => "'dan",
            'nde' => "'da", 'de' => "'da", 'nin' => "'ın", 'in' => "'ın", 'ne' => "'a", 'ye' => "'a", 'e' => "'a"];

        $text = preg_replace_callback("/{$core}(?:{$a}(ndeki|deki|nden|den|nde|de|nin|in|ne|ye|e)\b)?(\s+(?:illerinde|illerine|illeri|illerde|illere|illerimizde)\b)?/u",
            function (array $m) use ($suffixes) {
                $joiner = trim($m[1]) === 'veya' ? 'veya' : 've';
                $suffix = isset($m[2]) && $m[2] !== '' ? $suffixes[$m[2]] : '';
                $tail = isset($m[3]) && $m[3] !== '' ? ' '.str_replace(['illerimizde', 'illerinde', 'illerine', 'illeri', 'illerde', 'illere'], ['ilçelerimizde', 'ilçelerinde', 'ilçelerine', 'ilçeleri', 'ilçelerde', 'ilçelere'], trim($m[3])) : '';

                return 'Çerkezköy, Kapaklı, Çorlu '.$joiner.' Saray'.$suffix.$tail;
            }, $text) ?? $text;

        return $text;
    }

    /**
     * Kayıtlı tüm metinleri düzeltir. Edirne ve Kırklareli'nin kendi (kapalı) sayfalarına
     * dokunmaz; SEO ölçüm tablolarına (arama sorguları vb.) dokunmaz.
     *
     * @return array<string, int> "tablo.sütun" => değişen satır
     */
    public static function rewriteLegacy(bool $dryRun = false): array
    {
        $tables = ['settings', 'services', 'brands', 'blogs', 'blog_categories', 'faqs', 'features',
            'pages', 'projects', 'testimonials', 'districts', 'provinces'];
        $otherProvinces = DB::table('provinces')->whereIn('slug', ['edirne', 'kirklareli'])->pluck('id')->all();
        $changed = [];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $columns = collect(Schema::getColumns($table))
                ->filter(fn ($c) => preg_match('/char|text|json/i', (string) $c['type_name']) && $c['name'] !== 'slug')
                ->pluck('name');

            foreach ($columns as $column) {
                $query = DB::table($table)->where(fn ($q) => $q->where($column, 'like', '%Edirne%')->orWhere($column, 'like', '%Kırklareli%')->orWhere($column, 'like', '%K\\\\u0131rklareli%'));

                if ($table === 'provinces') {
                    $query->whereNotIn('id', $otherProvinces);
                } elseif ($table === 'districts') {
                    $query->whereNotIn('province_id', $otherProvinces);
                }

                $isTitle = str_contains($column, 'title') || in_array($column, ['name', 'question'], true);
                $select = $table === 'settings' ? ['id', 'key', $column] : ['id', $column];

                $query->orderBy('id')->select($select)->each(function ($row) use ($table, $column, $isTitle, $dryRun, &$changed) {
                    $before = (string) $row->{$column};
                    // Ayarlarda başlık olup olmadığını anahtar söyler (meta_title, site_title…).
                    $title = $isTitle || ($table === 'settings' && str_contains((string) $row->key, 'title'));
                    $after = static::fixStored($before, $title);

                    if ($after !== $before) {
                        $changed["{$table}.{$column}"] = ($changed["{$table}.{$column}"] ?? 0) + 1;

                        if (! $dryRun) {
                            DB::table($table)->where('id', $row->id)->update([$column => $after]);
                        }
                    }
                });
            }
        }

        return $changed;
    }

    /** JSON sütunu (SSS, listeler) ise içindeki metinleri düzeltip aynı biçimde geri yazar. */
    private static function fixStored(string $value, bool $title): string
    {
        $trimmed = ltrim($value);

        if ($trimmed !== '' && ($trimmed[0] === '[' || $trimmed[0] === '{')) {
            $data = json_decode($value, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                array_walk_recursive($data, function (&$v, $k) use ($title) {
                    if (is_string($v)) {
                        $v = static::fixText($v, $title || $k === 'question');
                    }
                });

                $unescaped = ! str_contains($value, '\\u');
                $encoded = json_encode($data, $unescaped ? JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES : 0);

                return $encoded === json_encode(json_decode($value, true), $unescaped ? JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES : 0) ? $value : $encoded;
            }
        }

        return static::fixText($value, $title);
    }
}
