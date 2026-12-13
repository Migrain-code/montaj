<?php

namespace App\Console\Commands;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\SeoKeyword;
use App\Models\Setting;
use App\Services\Ai\AiClient;
use App\Services\Ai\ArticleGenerator;
use App\Services\Seo\DuplicateMerger;
use App\Support\TurkishText;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * 13.12.2026 canlı site taramasında bulunan içerik hatalarının tek seferlik düzeltmesi.
 *
 * Varsayılan olarak YALNIZ LİSTELER; --apply ile uygular. İki kez çalıştırmak zararsızdır:
 * düzeltilmiş kayıt bulunamaz ve atlanır. Adres değişikliklerinde eski adres 301 ile
 * yenisine gider (SlugRedirectObserver / DuplicateMerger).
 */
class ApplySeoAuditFixes extends Command
{
    protected $signature = 'seo:audit-fixes {--apply : Değişiklikleri uygula (yoksa yalnız ne yapılacağını listeler)}';

    protected $description = 'Site taramasında bulunan adres, başlık ve kopya yazı hatalarını düzeltir';

    /** Adreste yazım hatası: eski → yeni. */
    private const SLUGS = [
        'corlu-gardiropt-montaji' => 'corlu-gardirop-montaji',
        'corlu-tv-uni-montaji' => 'corlu-tv-unitesi-montaji',
    ];

    /** Metni doğru (Kapaklı yer adı olarak geçiyor), yalnız başlığında Çerkezköy var. */
    private const RETITLE = [
        'cerkezkoy-kapakli-ikea-montaji' => [
            'slug' => 'kapakli-ikea-montaji',
            'title' => "Kapaklı'da IKEA Montajı: Adım Adım Uygulama",
            'meta_title' => "Kapaklı'da IKEA Montajı Rehberi",
            'meta_description' => "Kapaklı'da IKEA mobilya montajı: gerekli malzemeler, kurulum adımları ve dikkat edilecekler. Fotoğraf gönderin, WhatsApp'tan net fiyat alın.",
        ],
    ];

    /**
     * Metnin kendisi yanlış: "Kapaklı" ilçesi "kapaklı (kapılı)" mobilya diye yazılmış.
     * Düzeltilmiş yazarla yeniden yazılır, eski yazı yenisine birleştirilir (301).
     */
    private const REWRITE = [
        'cerkezkoy-kapakli-gardrop-montaji-kilavuz' => 'kapaklı gardırop montajı',
        'cerkezkoy-kapakli-tv-unitesi-montaji' => 'kapaklı tv ünitesi montajı',
        'cerkezkoy-kapakli-masa-sandalye-montaji' => 'kapaklı masa sandalye montajı',
        'cerkezkoy-kapakli-baza-montaji-kilavuz' => 'kapaklı baza montajı',
    ];

    /** Aynı konuda ikinci yazı → asıl yazı. */
    private const MERGE = [
        'tekirdag-yemek-odasi-montaji-2' => 'tekirdag-yemek-odasi-montaji',
    ];

    /** Genel yazı, ilçe kelimesini tutuyor: kelime serbest kalsın, ileride ilçeye özgü yazı açılsın. */
    private const RELEASE_KEYWORD = ['ofis-mobilyasi-montaji'];

    private const HOME_DESCRIPTION = "Çerkezköy, Kapaklı, Çorlu ve Saray'da mobilya montajı: gardırop, baza, TV ünitesi, IKEA ve ofis mobilyası. Fotoğraf gönderin, WhatsApp'tan net fiyat alın.";

    private bool $apply = false;

    private int $done = 0;

    public function handle(ArticleGenerator $writer, DuplicateMerger $merger, AiClient $ai): int
    {
        $this->apply = (bool) $this->option('apply');
        $this->line($this->apply ? 'UYGULANIYOR' : 'ÖNİZLEME — değişiklik yapılmaz. Uygulamak için "SEO tarama düzeltmelerini uygula".');

        foreach (self::SLUGS as $old => $new) {
            $this->step("Adres düzelt: /blog/{$old} → /blog/{$new}", fn () => $this->published($old)?->update(['slug' => $new]), $this->published($old) && ! Blog::where('slug', $new)->exists());
        }

        foreach (self::RETITLE as $old => $fields) {
            $this->step("Başlık ve adres: /blog/{$old} → /blog/{$fields['slug']} ({$fields['title']})", fn () => $this->published($old)?->update($fields), $this->published($old) && ! Blog::where('slug', $fields['slug'])->exists());
        }

        foreach (self::REWRITE as $old => $keyword) {
            $post = $this->published($old);
            $keyword = $post?->primary_keyword ?: $keyword;

            if ($post && ! $ai->isConfigured()) {
                $this->warn("  atlandı: /blog/{$old} — yapay zeka anahtarı tanımlı değil");

                continue;
            }

            $this->step("Yeniden yaz: /blog/{$old} → /blog/".TurkishText::slug($keyword)." (\"{$keyword}\", Kapaklı yer adı olarak)", function () use ($post, $keyword, $writer, $merger) {
                $fresh = $writer->generate($post->category ?? BlogCategory::query()->active()->firstOrFail(), [
                    'title' => Str::ucfirst($keyword),
                    'slug' => TurkishText::slug($keyword),
                    'primary_keyword' => $keyword,
                    'outline' => [],
                ], now());

                $fresh->forceFill([
                    'status' => Blog::STATUS_PUBLISHED,
                    'publish_at' => now()->subMinute(),
                    // Kapak görseli konuyla ilgili (gardırop, TV ünitesi…): yeni yazıya taşınır.
                    'image' => $fresh->image ?: $post->image,
                    'image_alt' => $fresh->image_alt ?: $post->image_alt,
                ])->save();

                $merger->merge($fresh, $post);
                $this->line('    yeni yazı: '.$fresh->url);
            }, $post !== null);
        }

        foreach (self::MERGE as $loser => $winner) {
            $from = $this->published($loser);
            $to = $this->published($winner);

            $this->step("Kopya yazıyı birleştir: /blog/{$loser} → /blog/{$winner}", fn () => $merger->merge($to, $from), $from && $to);
        }

        foreach (self::RELEASE_KEYWORD as $slug) {
            $post = $this->published($slug);
            $owned = $post ? SeoKeyword::query()->where('owner_blog_id', $post->getKey())->count() : 0;

            $this->step("Bölge kelimesini serbest bırak: /blog/{$slug} (\"{$post?->primary_keyword}\")", function () use ($post) {
                SeoKeyword::query()->where('owner_blog_id', $post->getKey())->update(['owner_blog_id' => null]);
                $post->update(['primary_keyword' => null]);
            }, $post && (filled($post->primary_keyword) || $owned > 0));
        }

        $current = (string) setting('meta_description');
        $this->step('Ana sayfa meta açıklaması: '.mb_strlen($current).' → '.mb_strlen(self::HOME_DESCRIPTION).' karakter', fn () => Setting::set('meta_description', self::HOME_DESCRIPTION), mb_strlen($current) > 160);

        $this->newLine();
        $this->info($this->apply ? "{$this->done} düzeltme uygulandı." : "{$this->done} düzeltme bekliyor.");

        return self::SUCCESS;
    }

    private function published(string $slug): ?Blog
    {
        // Birleştirilmiş yazı yanlışlıkla yeniden yayına çıkmış olabilir: tekrar yazılmasın.
        return Blog::query()->published()->whereNull('merged_into_id')->where('slug', $slug)->first();
    }

    private function step(string $label, callable $action, bool $needed): void
    {
        if (! $needed) {
            $this->line('  · zaten düzgün ya da bulunamadı: '.$label);

            return;
        }

        $this->done++;

        if (! $this->apply) {
            $this->line('  → '.$label);

            return;
        }

        try {
            $action();
            $this->info('  ✓ '.$label);
        } catch (Throwable $e) {
            $this->done--;
            $this->error('  ✗ '.$label.': '.$e->getMessage());
        }
    }
}
