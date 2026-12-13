<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\Service;
use App\Services\InternalLink\RelatedPosts;
use App\Support\SchemaOrg;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(): View
    {
        $posts = Blog::query()->published()->with('category')->orderByDesc('publish_at')->orderByDesc('id')->paginate(9);

        return view('blog.index', [
            'posts' => $posts,
            'categories' => BlogCategory::query()->active()->ordered()->withCount('publishedPosts')->get(),
            'activeCategory' => null,
            ...$this->paged($posts, route('blog.index'), 'Blog | Mobilya Montajı Hakkında Bilgiler',
                'Mobilya montajı, gardırop kurulumu, taşınma ve IKEA ürünleri hakkında Trakya bölgesinden pratik bilgiler ve adım adım montaj rehberleri.'),
            'jsonLd' => [SchemaOrg::breadcrumbs([
                ['name' => 'Ana Sayfa', 'url' => url('/')],
                ['name' => 'Blog', 'url' => route('blog.index')],
            ])],
        ]);
    }

    public function category(BlogCategory $category): View
    {
        abort_unless($category->is_active, 404);

        $breadcrumbs = [
            ['name' => 'Ana Sayfa', 'url' => url('/')],
            ['name' => 'Blog', 'url' => route('blog.index')],
            ['name' => $category->name, 'url' => $category->url],
        ];

        $posts = $category->posts()->published()->with('category')->orderByDesc('publish_at')->orderByDesc('id')->paginate(9);

        return view('blog.index', [
            'posts' => $posts,
            'categories' => BlogCategory::query()->active()->ordered()->withCount('publishedPosts')->get(),
            'activeCategory' => $category,
            ...$this->paged($posts, $category->url, $category->meta_title ?: $category->name.' – Mobilya Montaj Blogu',
                $category->meta_description ?: $category->description),
            'jsonLd' => [SchemaOrg::breadcrumbs($breadcrumbs)],
        ]);
    }

    public function show(string $slug, RelatedPosts $related): View
    {
        $post = Blog::query()->where('slug', $slug)->with('category')->firstOrFail();

        // Yayında değilse: birleştirilmişse 301, değilse 404.
        if (! $post->is_published) {
            abort(404);
        }

        $post->forceFill(['views' => $post->views + 1])->saveQuietly();

        $breadcrumbs = [
            ['name' => 'Ana Sayfa', 'url' => url('/')],
            ['name' => 'Blog', 'url' => route('blog.index')],
        ];

        if ($post->category) {
            $breadcrumbs[] = ['name' => $post->category->name, 'url' => $post->category->url];
        }

        $breadcrumbs[] = ['name' => $post->title, 'url' => $post->url];

        $jsonLd = [
            SchemaOrg::breadcrumbs($breadcrumbs),
            SchemaOrg::article($post),
        ];

        if ($faq = SchemaOrg::faq($post->faqs ?? [])) {
            $jsonLd[] = $faq;
        }

        return view('blog.show', [
            'post' => $post,
            'related' => $related->for($post),
            'neighbours' => $related->neighbours($post),
            'services' => Service::query()->active()->ordered()->get(),
            'breadcrumbs' => $breadcrumbs,
            'metaTitle' => $post->meta_title ?: $post->title,
            'metaDescription' => $post->meta_description ?: $post->summary,
            'canonical' => $post->url,
            'ogImage' => $post->image_url,
            'jsonLd' => $jsonLd,
        ]);
    }

    /**
     * Sayfalı liste için başlık, açıklama ve canonical.
     *
     * 2. ve sonraki sayfalar KENDİNE canonical verir: hepsi 1. sayfayı gösterirse Google
     * o sayfaları kopya sayıp taramayı bırakır ve yalnız oradan link alan eski yazılar
     * yetim kalır (canlı taramada görüldü). Başlık ve açıklama da sayfa numarasıyla
     * ayrışır; yoksa altı sayfa aynı başlığı taşır.
     *
     * @return array{metaTitle: string, metaDescription: ?string, canonical: string}
     */
    private function paged(LengthAwarePaginator $posts, string $url, string $title, ?string $description): array
    {
        $page = $posts->currentPage();

        // Son sayfadan ötesi boş liste döner; dizine "ince sayfa" olarak girmesin.
        abort_if($page > max(1, $posts->lastPage()), 404);

        if ($page <= 1) {
            return ['metaTitle' => $title, 'metaDescription' => $description, 'canonical' => $url];
        }

        return [
            'metaTitle' => $title.' – Sayfa '.$page,
            'metaDescription' => trim('Sayfa '.$page.'/'.$posts->lastPage().'. '.$description),
            'canonical' => $url.'?page='.$page,
        ];
    }

    /** RSS: yeni yazıların arama motorları ve okuyucular tarafından hızlı keşfi için. */
    public function feed(): Response
    {
        $xml = Cache::remember('blog.feed', now()->addMinutes(30), fn () => view('blog.feed', [
            'posts' => Blog::query()->published()->with('category')->orderByDesc('publish_at')->limit(30)->get(),
        ])->render());

        return response($xml, 200)->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }
}
