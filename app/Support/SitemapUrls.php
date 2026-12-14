<?php

namespace App\Support;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\Brand;
use App\Models\District;
use App\Models\Page;
use App\Models\Project;
use App\Models\Province;
use App\Models\Service;
use App\Models\Testimonial;

/**
 * Dizine açık adreslerin TEK listesi: site haritası, IndexNow bildirimi ve dizin kontrolü
 * (index_statuses) bunu kullanır. İki ayrı liste tutulursa biri güncellenip diğeri
 * unutulur ve kapalı bir sayfa arama motorlarına "yeni sayfa" diye bildirilir.
 */
class SitemapUrls
{
    /** @return array<int, array{loc: string, lastmod?: mixed, priority: string, changefreq: string}> */
    public static function all(): array
    {
        $urls = [
            ['loc' => url('/'), 'priority' => '1.0', 'changefreq' => 'weekly'],
            ['loc' => route('services.index'), 'priority' => '0.9', 'changefreq' => 'weekly'],
            ['loc' => route('brands.index'), 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['loc' => route('blog.index'), 'priority' => '0.8', 'changefreq' => 'daily'],
            ['loc' => route('regions.index'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('gallery.index'), 'priority' => '0.6', 'changefreq' => 'weekly'],
            ['loc' => route('projects.index'), 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['loc' => route('about'), 'priority' => '0.5', 'changefreq' => 'monthly'],
            ['loc' => route('faq'), 'priority' => '0.5', 'changefreq' => 'monthly'],
            ['loc' => route('contact'), 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => route('quote.create'), 'priority' => '0.7', 'changefreq' => 'monthly'],
        ];

        // Yorum sayfası yalnız yayında yorum varken: boş liste noindex'tir.
        if (Testimonial::query()->active()->exists()) {
            $urls[] = ['loc' => route('testimonials.index'), 'priority' => '0.6', 'changefreq' => 'weekly'];
        }

        foreach (Service::query()->active()->ordered()->get() as $service) {
            $urls[] = ['loc' => $service->url, 'lastmod' => $service->updated_at, 'priority' => '0.9', 'changefreq' => 'monthly'];
        }

        // Kendi hizmet sayfasına bağlı marka haritaya GİRMEZ: adresi 301 döner.
        foreach (Brand::query()->active()->whereNull('service_id')->ordered()->get() as $brand) {
            $urls[] = ['loc' => $brand->url, 'lastmod' => $brand->updated_at, 'priority' => '0.7', 'changefreq' => 'monthly'];
        }

        foreach (Province::query()->active()->ordered()->get() as $province) {
            $urls[] = ['loc' => $province->url, 'lastmod' => $province->updated_at, 'priority' => '0.8', 'changefreq' => 'monthly'];
        }

        foreach (District::query()->active()->with('province')->get() as $district) {
            if ($district->province?->is_active) {
                $urls[] = ['loc' => $district->url, 'lastmod' => $district->updated_at, 'priority' => '0.7', 'changefreq' => 'monthly'];
            }
        }

        // Blog kategorileri: dizine açık sayfalar ve yazılara giden ikinci yol. Boş kategori
        // girmez; yazısız liste sayfası "ince içerik" sayılır.
        foreach (BlogCategory::query()->active()->ordered()->withCount('publishedPosts')->get() as $category) {
            if ($category->published_posts_count > 0) {
                $urls[] = ['loc' => $category->url, 'priority' => '0.5', 'changefreq' => 'weekly'];
            }
        }

        // Blog yazıları: yayın tarihi gelmiş olanlar.
        foreach (Blog::query()->published()->orderByDesc('publish_at')->get() as $post) {
            $urls[] = ['loc' => $post->url, 'lastmod' => $post->updated_at, 'priority' => '0.6', 'changefreq' => 'monthly'];
        }

        // Tamamlanan işler: her biri gerçek fotoğraflı, kendine ait bir sayfa.
        foreach (Project::query()->active()->ordered()->get() as $project) {
            $urls[] = ['loc' => $project->url, 'lastmod' => $project->updated_at, 'priority' => '0.6', 'changefreq' => 'monthly'];
        }

        foreach (Page::query()->active()->get() as $page) {
            $urls[] = ['loc' => $page->url, 'lastmod' => $page->updated_at, 'priority' => '0.3', 'changefreq' => 'yearly'];
        }

        return $urls;
    }
}
