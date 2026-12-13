<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\Brand;
use App\Models\District;
use App\Models\InternalLinkRule;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\Setting;
use App\Services\Ai\ArticleGenerator;
use App\Services\Seo\ContentRegistry;
use App\Services\Seo\ContentScorer;
use App\Services\Seo\DuplicateMerger;
use App\Support\SeoIssue;
use App\Support\SitemapUrls;
use App\Support\SlugInspector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Canlı site taramasında (dostmontaj.com, 97 adres) bulunan sorunların düzeltmeleri.
 */
class SeoAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function blogPost(string $slug, string $title, array $attributes = []): Blog
    {
        static $minute = 0;
        $minute++;

        return Blog::create(array_merge([
            'blog_category_id' => BlogCategory::query()->value('id'),
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $title.' hakkında kısa özet.',
            'body_html' => '<p>'.$title.' metni.</p>',
            'status' => Blog::STATUS_PUBLISHED,
            'publish_at' => now()->subDays(30)->addMinutes($minute),
        ], $attributes));
    }

    // ---------- Blog sayfalaması ----------

    public function test_blog_pages_after_the_first_have_their_own_canonical_and_title(): void
    {
        Blog::query()->delete();

        foreach (range(1, 12) as $i) {
            $this->blogPost('yazi-'.$i, 'Yazı '.$i);
        }

        $first = $this->get('/blog')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.route('blog.index').'">', $first);

        $second = $this->get('/blog?page=2')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.route('blog.index').'?page=2">', $second);
        $this->assertMatchesRegularExpression('/<title>[^<]*Sayfa 2/u', $second);

        // Son sayfadan ötesi boş liste: dizine girmesin.
        $this->get('/blog?page=9')->assertNotFound();
    }

    // ---------- İlgili yazılar ----------

    public function test_related_posts_follow_the_topic_and_no_post_is_left_without_links(): void
    {
        Blog::query()->delete();

        $posts = collect([
            $this->blogPost('corlu-baza-montaji', 'Çorlu Baza Montajı'),
            $this->blogPost('saray-tv-unitesi-montaji', 'Saray TV Ünitesi Montajı'),
            $this->blogPost('kapakli-baza-montaji', 'Kapaklı Baza Montajı'),
            $this->blogPost('mentese-ayari', 'Menteşe Ayarı Nasıl Yapılır'),
            $this->blogPost('saray-gardirop-montaji', 'Saray Gardırop Montajı'),
            $this->blogPost('ofis-tasinma-listesi', 'Ofis Taşınma Kontrol Listesi'),
        ]);

        $html = $this->get('/blog/corlu-baza-montaji')->assertOk()->getContent();
        $related = substr($html, strpos($html, 'İlgili yazılar'));
        // Aynı konu (baza) en başta; en yeni yazı değil.
        $this->assertStringContainsString('/blog/kapakli-baza-montaji', substr($related, 0, 600));

        // Önceki/sonraki zinciri: her yazı en az bir başka yazıdan link alır.
        $linked = [];

        foreach ($posts as $post) {
            $page = $this->get('/blog/'.$post->slug)->assertOk()->getContent();

            foreach ($posts as $other) {
                if ($other->isNot($post) && str_contains($page, 'href="'.$other->url.'"')) {
                    $linked[$other->slug] = true;
                }
            }
        }

        $this->assertSame($posts->pluck('slug')->sort()->values()->all(), collect(array_keys($linked))->sort()->values()->all());
    }

    // ---------- Yönlendirmeye giden iç link ----------

    public function test_home_links_a_brand_with_its_own_service_page_directly(): void
    {
        $service = Service::query()->active()->firstOrFail();
        $brand = Brand::query()->create(['name' => 'Deneme Marka', 'slug' => 'deneme-marka', 'service_id' => $service->getKey(), 'is_active' => true]);

        // Ana sayfa şeridi ve her sayfadaki menü: 301 dönen adrese link verilmez.
        foreach (['/', '/hizmetler', '/blog'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();

            $this->assertStringNotContainsString('href="'.url('/markalar/'.$brand->slug).'"', $html, $page.' yönlendirmeye link veriyor');
        }

        $this->assertStringContainsString('href="'.$service->url.'"', $html);
    }

    // ---------- Site haritası ----------

    public function test_sitemap_lists_blog_categories_that_have_posts(): void
    {
        $full = BlogCategory::query()->firstOrFail();
        $empty = BlogCategory::query()->create(['name' => 'Boş Kategori', 'slug' => 'bos-kategori', 'is_active' => true]);
        $this->blogPost('kategori-yazisi', 'Kategori Yazısı', ['blog_category_id' => $full->getKey()]);

        $locs = collect(SitemapUrls::all())->pluck('loc');

        $this->assertContains($full->url, $locs);
        $this->assertNotContains($empty->url, $locs, 'yazısız kategori ince sayfadır');
    }

    // ---------- Adres değişince 301 ----------

    public function test_changing_a_slug_redirects_the_old_address(): void
    {
        $post = $this->blogPost('corlu-gardiropt-montaji', 'Çorlu Gardırop Montajı');

        $post->update(['slug' => 'corlu-gardirop-montaji']);

        $redirect = Redirect::query()->where('source', Redirect::SOURCE_SLUG_CHANGE)->firstOrFail();
        $this->assertSame('/blog/corlu-gardiropt-montaji', $redirect->from_path);
        $this->assertSame('/blog/corlu-gardirop-montaji', $redirect->to_path);

        $this->get('/blog/corlu-gardiropt-montaji')->assertRedirect('/blog/corlu-gardirop-montaji')->assertStatus(301);
        $this->get('/blog/corlu-gardirop-montaji')->assertOk();
    }

    // ---------- SEO Merkezi: yeni kontroller ----------

    public function test_slug_inspector_finds_typos_seen_on_the_live_site(): void
    {
        $this->assertSame(['gardiropt'], SlugInspector::typos('corlu-gardiropt-montaji', ["Çorlu'da Gardırop Montajı"]));
        $this->assertSame(['uni'], SlugInspector::typos('corlu-tv-uni-montaji', ["Çorlu'da TV Ünitesi Montajı"]));
        $this->assertSame(['gardrop'], SlugInspector::typos('kapakli-gardrop-montaji', ['Kapaklı Gardırop Montajı']));

        // Ekler, iyelik ve başlıkta olmayan sıradan sözcükler hata değildir.
        $this->assertSame([], SlugInspector::typos('saray-ikea-gardiroplari-montaji', ["Saray'da IKEA Gardırop Montajı"]));
        $this->assertSame([], SlugInspector::typos('hizmetler', ['Mobilya Montaj Hizmetlerimiz']));
        $this->assertSame([], SlugInspector::typos('corlu-mobilya-montaji-icin-gerekli-aletler', ['Mobilya Montajında Kullanılan Aletler']));
        $this->assertSame([], SlugInspector::typos('kapakli-kitapligi-montaji', ['Kapaklı Kitaplık Montajı']));

        $this->assertTrue(SlugInspector::isNumbered('tekirdag-yemek-odasi-montaji-2'));
        $this->assertFalse(SlugInspector::isNumbered('ikea-pax-kurulum-suresi'));
    }

    public function test_scorer_flags_wrong_region_numbered_slug_and_typo(): void
    {
        $this->assertTrue(District::query()->where('slug', 'kapakli')->where('is_active', true)->exists());

        $issues = fn (Blog $blog) => app(ContentScorer::class)->score(app(ContentRegistry::class)->forModel($blog))['issues'];

        // "kapaklı baza" kelimesi → "Çerkezköy'de Kapaklı Baza" başlığı: ilçe adı kapılı diye okunmuş.
        $wrong = $this->blogPost('cerkezkoy-kapakli-baza-montaji', "Çerkezköy'de Kapaklı Baza Montajı", ['primary_keyword' => 'kapaklı baza montajı']);
        $this->assertContains(SeoIssue::REGION_MISMATCH, $issues($wrong));

        $right = $this->blogPost('kapakli-baza-montaji', "Kapaklı'da Baza Montajı", ['primary_keyword' => 'kapaklı baza montajı']);
        $this->assertNotContains(SeoIssue::REGION_MISMATCH, $issues($right));
        $this->assertNotContains(SeoIssue::SLUG_TYPO, $issues($right));

        $numbered = $this->blogPost('tekirdag-yemek-odasi-montaji-2', "Tekirdağ'da Yemek Odası Montajı");
        $this->assertContains(SeoIssue::SLUG_NUMBERED, $issues($numbered));

        $typo = $this->blogPost('corlu-tv-uni-montaji', "Çorlu'da TV Ünitesi Montajı");
        $this->assertContains(SeoIssue::SLUG_TYPO, $issues($typo));

        // Puan değişmez: uyarılar mevcut skorları kaydırmasın. Aynı yazı, ana kelimesi
        // silinince bölge uyarısı kalkar; puan aynı kalmalı.
        $withWarning = app(ContentScorer::class)->score(app(ContentRegistry::class)->forModel($wrong));
        $wrong->update(['primary_keyword' => null]);
        $withoutWarning = app(ContentScorer::class)->score(app(ContentRegistry::class)->forModel($wrong->fresh()));
        $this->assertNotContains(SeoIssue::REGION_MISMATCH, $withoutWarning['issues']);
        $this->assertSame($withoutWarning['score'], $withWarning['score']);
    }

    // ---------- AI yazar: yer adı karışıklığı ----------

    public function test_writer_keeps_the_district_in_title_and_address(): void
    {
        config(['seo.ai.api_key' => 'test-key', 'seo.ai.base_url' => 'https://openrouter.ai/api/v1', 'seo.ai.model' => 'test/model']);

        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'title' => "Çerkezköy'de Kapaklı Baza Montajı",
            'slug' => 'cerkezkoy-kapakli-baza-montaji-kilavuz',
            'meta_title' => "Çerkezköy'de Kapaklı Baza Montajı",
            'meta_description' => 'Kapaklı baza montajı rehberi.',
            'body_html' => '<h2>Bölüm</h2><p>'.str_repeat('metin ', 800).'</p>',
            'faqs' => [],
        ], JSON_UNESCAPED_UNICODE)]]]])]);

        $blog = app(ArticleGenerator::class)->generate(BlogCategory::first(), [
            'title' => 'Kapaklı baza montajı',
            'slug' => 'kapakli-baza-montaji',
            'primary_keyword' => 'kapaklı baza montajı',
            'outline' => [],
        ]);

        $this->assertSame('kapakli-baza-montaji', $blog->slug, 'adres kelimeden üretilmeli, başka ilçe eklenmemeli');
        $this->assertStringNotContainsString('Çerkezköy', $blog->title);
        $this->assertStringNotContainsString('Çerkezköy', $blog->meta_title);
        $this->assertStringContainsString('Kapaklı', $blog->title);

        // Prompt modele yer adı olduğunu açıkça söyler.
        Http::assertSent(fn ($request) => str_contains($request->body(), 'YER ADI'));
    }

    // ---------- Bölge sayfası yapılandırılmış verisi ----------

    public function test_district_page_describes_the_service_and_its_area(): void
    {
        $district = District::query()->where('slug', 'kapakli')->with('province')->firstOrFail();

        $html = $this->get($district->url)->assertOk()->getContent();

        $this->assertStringContainsString('"@type":"Service"', $html);
        $this->assertStringContainsString('"areaServed":{"@type":"City","name":"Kapaklı"', $html);
        $this->assertStringContainsString('#business"}', $html);
    }

    // ---------- Tek seferlik düzeltme komutu ----------

    public function test_audit_fix_command_previews_then_applies_once(): void
    {
        config(['seo.ai.api_key' => 'test-key', 'seo.ai.base_url' => 'https://openrouter.ai/api/v1', 'seo.ai.model' => 'test/model']);

        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'title' => "Kapaklı'da Gardırop Montajı",
            'slug' => 'x',
            'meta_title' => "Kapaklı'da Gardırop Montajı",
            'meta_description' => "Kapaklı'da gardırop montajı rehberi.",
            'body_html' => '<h2>Bölüm</h2><p>'.str_repeat('metin ', 800).'</p>',
            'faqs' => [],
        ], JSON_UNESCAPED_UNICODE)]]]])]);

        $typo = $this->blogPost('corlu-gardiropt-montaji', "Çorlu'da Gardırop Montajı");
        $wrong = $this->blogPost('cerkezkoy-kapakli-gardrop-montaji-kilavuz', "Çerkezköy'de Kapaklı Gardırop Montajı", ['primary_keyword' => 'kapaklı gardırop montajı', 'image' => 'blog/gardirop.webp']);
        $original = $this->blogPost('tekirdag-yemek-odasi-montaji', "Tekirdağ'da Yemek Odası Montajı");
        $copy = $this->blogPost('tekirdag-yemek-odasi-montaji-2', "Tekirdağ'da Yemek Odası Montajı Kolay Adımlar");
        Setting::set('meta_description', str_repeat('uzun açıklama ', 14));

        // Önizleme hiçbir şeyi değiştirmez.
        $this->artisan('seo:audit-fixes')->assertSuccessful();
        $this->assertSame('corlu-gardiropt-montaji', $typo->fresh()->slug);
        Http::assertNothingSent();

        $this->artisan('seo:audit-fixes', ['--apply' => true])->assertSuccessful();

        $this->assertSame('corlu-gardirop-montaji', $typo->fresh()->slug);
        $this->get('/blog/corlu-gardiropt-montaji')->assertStatus(301)->assertRedirect('/blog/corlu-gardirop-montaji');

        $fresh = Blog::query()->where('slug', 'kapakli-gardirop-montaji')->firstOrFail();
        $this->assertTrue($fresh->is_published);
        $this->assertSame('blog/gardirop.webp', $fresh->image, 'kapak görseli yeni yazıya taşınmalı');
        $this->assertFalse($wrong->fresh()->is_published);
        $this->get('/blog/cerkezkoy-kapakli-gardrop-montaji-kilavuz')->assertStatus(301)->assertRedirect('/blog/kapakli-gardirop-montaji');

        $this->assertSame($original->getKey(), $copy->fresh()->merged_into_id);
        $this->assertLessThanOrEqual(160, mb_strlen((string) setting('meta_description')));

        // İkinci çalıştırma zararsız: yeni yazı üretilmez.
        $before = Blog::query()->count();
        $this->artisan('seo:audit-fixes', ['--apply' => true])->assertSuccessful();
        $this->assertSame($before, Blog::query()->count());
    }

    // ---------- Birleştirme kalıcı olmalı ----------

    public function test_scheduled_publishing_does_not_bring_a_merged_post_back(): void
    {
        $winner = $this->blogPost('tekirdag-yemek-odasi-montaji', 'Tekirdağ yemek odası montajı');
        $loser = $this->blogPost('tekirdag-yemek-odasi-montaji-2', 'Tekirdağ yemek odası montajı 2');

        app(DuplicateMerger::class)->merge($winner, $loser);
        $this->artisan('blog:publish-due')->assertSuccessful();

        $this->assertSame(Blog::STATUS_DRAFT, $loser->fresh()->status);
        $this->get('/blog/tekirdag-yemek-odasi-montaji-2')->assertRedirect('/blog/tekirdag-yemek-odasi-montaji')->assertStatus(301);

        // Hatalı sürümde geri yayına çıkmış olanları migration tekrar taslağa alır.
        $loser->forceFill(['status' => Blog::STATUS_PUBLISHED])->saveQuietly();
        (require database_path('migrations/2026_12_13_000005_unpublish_merged_blogs.php'))->up();
        $this->assertSame(Blog::STATUS_DRAFT, $loser->fresh()->status);
        $this->assertSame(Blog::STATUS_PUBLISHED, $winner->fresh()->status);

        // Düzeltme komutu birleştirilmiş yazıyı bir daha ele almaz.
        $loser->forceFill(['status' => Blog::STATUS_PUBLISHED])->saveQuietly();
        $this->artisan('seo:audit-fixes')->expectsOutputToContain('zaten düzgün ya da bulunamadı: Kopya yazıyı birleştir')->assertSuccessful();
    }

    // ---------- Kayıtlı iç linkler yeni adrese geçer ----------

    public function test_stored_links_follow_a_changed_address_or_a_merge(): void
    {
        $target = $this->blogPost('corlu-gardiropt-montaji', 'Çorlu gardırop montajı');
        $other = $this->blogPost('corlu-gardiropt-montaji-2', 'Çorlu gardırop montajı 2');
        $linking = $this->blogPost('baza', 'Baza', ['body_html' => '<p><a href="/blog/corlu-gardiropt-montaji">a</a> '
            .'<a href="'.url('/blog/corlu-gardiropt-montaji').'/#x">b</a> <a href="/blog/corlu-gardiropt-montaji-2">c</a></p>']);
        $district = District::query()->where('slug', 'kapakli')->firstOrFail();
        $district->forceFill(['content' => '<p><a href="/blog/corlu-gardiropt-montaji?ref=1">d</a></p>'])->saveQuietly();
        $rule = InternalLinkRule::create(['anchor_text' => 'çorlu gardırop', 'target_url' => '/blog/corlu-gardiropt-montaji', 'scope_type' => 'blog', 'is_active' => true]);
        $updatedAt = $linking->fresh()->updated_at;

        $target->update(['slug' => 'corlu-gardirop-montaji']);

        $body = $linking->fresh()->body_html;
        $this->assertStringContainsString('href="/blog/corlu-gardirop-montaji">a', $body);
        $this->assertStringContainsString('href="/blog/corlu-gardirop-montaji#x">b', $body);
        $this->assertStringContainsString('href="/blog/corlu-gardiropt-montaji-2">c', $body, 'daha uzun adres değişmez');
        $this->assertStringContainsString('href="/blog/corlu-gardirop-montaji?ref=1"', $district->fresh()->content);
        $this->assertSame('/blog/corlu-gardirop-montaji', $rule->fresh()->target_url);
        $this->assertEquals($updatedAt, $linking->fresh()->updated_at, 'link düzeltmesi içerik değişikliği sayılmaz');

        // Birleştirme: kaybedene giden link kazanana gider.
        app(DuplicateMerger::class)->merge($target->fresh(), $other);
        $this->assertStringContainsString('href="/blog/corlu-gardirop-montaji">c', $linking->fresh()->body_html);

        // Önceden kalmış linkler: migration hepsini düzeltir (zincir son hedefe).
        $linking->forceFill(['body_html' => '<p><a href="/blog/corlu-gardiropt-montaji-2">e</a></p>'])->saveQuietly();
        (require database_path('migrations/2026_12_13_000006_rewrite_links_to_redirected_pages.php'))->up();
        $this->assertSame('<p><a href="/blog/corlu-gardirop-montaji">e</a></p>', $linking->fresh()->body_html);
    }
}
