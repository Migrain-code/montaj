<?php

namespace App\Support;

/**
 * Adres (slug) ile başlık arasındaki tutarsızlıkları bulur — deterministik, AI yok.
 *
 * Canlı taramada görülenler: "corlu-gardiropt-montaji" (gardırop), "corlu-tv-uni-montaji"
 * (ünitesi), "tekirdag-yemek-odasi-montaji-2" (aynı konuda ikinci yazı). Adres bir kez
 * dizine girdikten sonra düzeltmek 301 ister; erken yakalamak ucuzdur.
 */
class SlugInspector
{
    /**
     * Türkçe ekler (katlanmış). Başlıktaki sözcük + ek = adresteki sözcük (ya da tersi)
     * ise yazım hatası değildir: "gardirop" ↔ "gardiroplari", "kilavuz" ↔ "kilavuzu".
     */
    private const SUFFIXES = [
        '', 'i', 'u', 'a', 'e', 'si', 'su', 'in', 'un', 'nin', 'nun', 'yi', 'yu', 'ya', 'ye',
        'da', 'de', 'ta', 'te', 'dan', 'den', 'tan', 'ten', 'daki', 'deki', 'taki', 'teki',
        'nda', 'nde', 'ndaki', 'ndeki', 'lar', 'ler', 'lari', 'leri', 'larin', 'lerin',
        'li', 'lu', 'lik', 'luk', 'ligi', 'lugu', 'ki', 'yla', 'yle', 'la', 'le', 'na', 'ne',
        'im', 'imiz', 'iniz', 'um', 'umuz', 'unuz', 'miz', 'niz', 'muz', 'nuz', 'imizi', 'larimiz', 'lerimiz',
    ];

    /**
     * Başlıktaki bir sözcüğün bozulmuş hâli gibi duran adres sözcükleri.
     * Başlıkla hiç ilgisi olmayan sözcük ("icin") hata sayılmaz; yalnız bir başlık
     * sözcüğüne çok benzeyip ondan farklı olanlar ("gardiropt", "uni").
     *
     * @param  array<int, string|null>  $texts  başlık, meta başlık, ana kelime
     * @return array<int, string>
     */
    public static function typos(?string $slug, array $texts): array
    {
        $titleWords = self::words(implode(' ', array_map('strval', $texts)));

        if ($titleWords === [] || blank($slug)) {
            return [];
        }

        $typos = [];

        foreach (explode('-', (string) $slug) as $token) {
            if (strlen($token) < 3 || ctype_digit($token) || in_array($token, $titleWords, true)) {
                continue;
            }

            if (self::isInflection($token, $titleWords)) {
                continue;
            }

            foreach ($titleWords as $word) {
                $close = strlen($word) >= 4 && levenshtein($token, $word) <= (strlen($word) >= 7 ? 2 : 1);
                // Kırpılmış sözcük: "uni" ← "unitesi" (ek değil, sözcüğün kendisi kesilmiş).
                $truncated = strlen($word) - strlen($token) >= 3 && str_starts_with($word, $token);

                if ($close || $truncated) {
                    $typos[] = $token;

                    break;
                }
            }
        }

        return array_values(array_unique($typos));
    }

    /** Adres "-2", "-3" ile bitiyor mu? Aynı başlıkla ikinci içerik açıldığının işareti. */
    public static function isNumbered(?string $slug): bool
    {
        return (bool) preg_match('/-\d{1,3}$/', (string) $slug);
    }

    /** @param  array<int, string>  $titleWords */
    private static function isInflection(string $token, array $titleWords): bool
    {
        foreach ($titleWords as $word) {
            foreach (self::SUFFIXES as $suffix) {
                if ($token === $word.$suffix || $word === $token.$suffix) {
                    return true;
                }
            }

            // Ünsüz yumuşaması: "kitaplik" ↔ "kitapligi", "dolap" ↔ "dolabi".
            $soft = strtr(substr($word, -1), ['k' => 'g', 'p' => 'b', 't' => 'd', 'c' => 'c']);
            $stem = substr($word, 0, -1).$soft;

            foreach (self::SUFFIXES as $suffix) {
                if ($suffix !== '' && $token === $stem.$suffix) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private static function words(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', TurkishText::fold($text)) ?: [];

        return array_values(array_unique(array_filter($words, fn ($w) => strlen($w) >= 2)));
    }
}
