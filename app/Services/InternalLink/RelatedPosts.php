<?php

namespace App\Services\InternalLink;

use App\Models\Blog;
use App\Models\District;
use App\Models\Province;
use App\Support\TurkishText;
use Illuminate\Support\Collection;

/**
 * Yazı sayfasının altındaki "İlgili yazılar" ve önceki/sonraki yazı bağlantıları.
 *
 * Eskiden aynı kategorinin EN YENİ üç yazısı gösteriliyordu: her yazı aynı üç yeni yazıya
 * link veriyor, eski yazılara hiçbir yazıdan link gitmiyordu. Canlı taramada 50 yazının
 * 11'i hiçbir sayfadan link almıyordu (yalnız sayfalı blog listesinden ulaşılabiliyordu).
 *
 * Şimdi:
 *   - ilgili yazılar KONUYA göre seçilir (başlık ve ana kelimedeki ortak sözcükler);
 *   - önceki/sonraki yazı bağlantısı her yazıyı yayın sırasındaki komşularına bağlar. Bu
 *     zincir sayesinde HER yazı en az bir (çoğu iki) yazıdan link alır; yetim yazı kalmaz.
 */
class RelatedPosts
{
    /** Konu ayırt etmeyen sözcükler (katlanmış). */
    private const STOPWORDS = [
        'montaj', 'montaji', 'montajinda', 'montajinin', 'kurulum', 'kurulumu', 'rehber', 'rehberi',
        'kilavuz', 'kilavuzu', 'adim', 'nasil', 'yapilir', 'icin', 'ile', 'gerekli', 'gerekenler',
        'ipuclari', 'bilgiler', 'bilgileri', 'hakkinda', 'kolay', 'pratik', 'hizli', 'neler', 'nedir',
        'dikkat', 'edilmesi', 'bilmeniz', 'yoldan', 'uygulama', 'hizmeti', 'mobilya',
    ];

    /** Aday havuzu: çok büyük sitede her istekte bütün yazıları çekmemek için. */
    private const POOL = 300;

    /** @return Collection<int, Blog> */
    public function for(Blog $post, int $limit = 3): Collection
    {
        $own = $this->words($post);

        $scored = $this->pool($post)
            ->map(fn (Blog $candidate) => [
                'post' => $candidate,
                'score' => $this->overlap($own, $this->words($candidate))
                    + ($candidate->blog_category_id === $post->blog_category_id ? 0.25 : 0),
                // Eşit puanda yayın tarihi yakın olan önce: aynı dönemin yazıları birbirine bağlanır.
                'distance' => abs(($candidate->publish_at?->getTimestamp() ?? 0) - ($post->publish_at?->getTimestamp() ?? 0)),
            ])
            ->filter(fn ($row) => $row['score'] >= 1)
            ->sort(fn ($a, $b) => [$b['score'], $a['distance']] <=> [$a['score'], $b['distance']])
            ->pluck('post')
            ->take($limit)
            ->values();

        return $scored;
    }

    /**
     * Yayın sırasındaki komşular. Önceki = bir önce yayımlanan, sonraki = bir sonra.
     *
     * @return array{previous: ?Blog, next: ?Blog}
     */
    public function neighbours(Blog $post): array
    {
        $at = $post->publish_at;

        if (! $at) {
            return ['previous' => null, 'next' => null];
        }

        $base = fn () => Blog::query()->published()->whereKeyNot($post->getKey())->select(['id', 'title', 'slug', 'publish_at']);

        return [
            'previous' => $base()
                ->where(fn ($q) => $q->where('publish_at', '<', $at)
                    ->orWhere(fn ($q) => $q->where('publish_at', $at)->where('id', '<', $post->getKey())))
                ->orderByDesc('publish_at')->orderByDesc('id')->first(),
            'next' => $base()
                ->where(fn ($q) => $q->where('publish_at', '>', $at)
                    ->orWhere(fn ($q) => $q->where('publish_at', $at)->where('id', '>', $post->getKey())))
                ->orderBy('publish_at')->orderBy('id')->first(),
        ];
    }

    /** @return Collection<int, Blog> */
    private function pool(Blog $post): Collection
    {
        return Blog::query()->published()
            ->whereKeyNot($post->getKey())
            ->select(['id', 'title', 'slug', 'primary_keyword', 'blog_category_id', 'publish_at'])
            ->orderByDesc('publish_at')
            ->limit(self::POOL)
            ->get();
    }

    /**
     * Ortak sözcük puanı. Konu sözcüğü (gardırop, baza) 1, yer adı (Çorlu) 0,5 puan: okuyucu
     * için "aynı iş" yazısı "aynı ilçe" yazısından daha ilgilidir.
     *
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    private function overlap(array $a, array $b): float
    {
        $regions = $this->regionStems();

        return array_sum(array_map(
            fn (string $stem) => in_array($stem, $regions, true) ? 0.5 : 1.0,
            array_intersect($a, $b),
        ));
    }

    /**
     * Başlık ve ana kelimedeki sözcük kökleri. İlk 6 harf kök sayılır: "gardırop" ile
     * "gardıropları", "kitaplık" ile "kitaplığı" aynı konudur.
     *
     * @return array<int, string>
     */
    private function words(Blog $post): array
    {
        $text = TurkishText::fold($post->title.' '.$post->primary_keyword);
        $words = array_filter(preg_split('/[^a-z0-9]+/', $text) ?: [], fn ($w) => strlen($w) >= 3);
        $words = array_diff($words, self::STOPWORDS);

        return array_values(array_unique(array_map(fn ($w) => substr($w, 0, 6), $words)));
    }

    /** @var array<int, string>|null */
    private ?array $regionStems = null;

    /** @return array<int, string> */
    private function regionStems(): array
    {
        return $this->regionStems ??= Province::query()->pluck('name')
            ->merge(District::query()->pluck('name'))
            ->map(fn ($name) => substr(TurkishText::fold((string) $name), 0, 6))
            ->unique()->values()->all();
    }
}
