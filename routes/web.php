<?php

use App\Http\Controllers\AdminFileController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TestimonialController;
use App\Services\Seo\IndexNow;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/hizmetler', [ServiceController::class, 'index'])->name('services.index');
Route::get('/markalar', [BrandController::class, 'index'])->name('brands.index');
Route::get('/markalar/{brand:slug}', [BrandController::class, 'show'])
    ->where('brand', '[a-z0-9\-]+')
    ->name('brands.show');
Route::get('/bolgeler', [RegionController::class, 'index'])->name('regions.index');
Route::get('/galeri', [GalleryController::class, 'index'])->name('gallery.index');
// İşlerimiz: /{slug} ve /{il}/{ilçe} desenlerinden ÖNCE gelmeli.
Route::get('/islerimiz', [ProjectController::class, 'index'])->name('projects.index');
Route::get('/islerimiz/{slug}', [ProjectController::class, 'show'])
    ->where('slug', '[a-z0-9\-]+')
    ->name('projects.show');
Route::get('/hakkimizda', [PageController::class, 'about'])->name('about');
Route::get('/sss', [PageController::class, 'faq'])->name('faq');
Route::get('/iletisim', [ContactController::class, 'index'])->name('contact');

Route::get('/teklif-al', [QuoteController::class, 'create'])->name('quote.create');
Route::post('/teklif-al', [QuoteController::class, 'store'])->middleware('throttle:quote')->name('quote.store');
Route::get('/teklif-al/tesekkurler', [QuoteController::class, 'thanks'])->name('quote.thanks');

// Müşteri yorumları: siteden gelen yorum onay bekler, panelden onaylanınca yayınlanır.
Route::get('/yorumlar', [TestimonialController::class, 'index'])->name('testimonials.index');
Route::post('/yorumlar', [TestimonialController::class, 'store'])->middleware('throttle:review')->name('testimonials.store');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// robots.txt AI ajanlarını AÇIKÇA karşılar ve llms.txt adresini duyurur (spec §3.9).
Route::get('/robots.txt', function () {
    $lines = ['User-agent: *', 'Allow: /'];

    foreach (['/admin', '/admin-files/', '/teklif-al/tesekkurler'] as $disallow) {
        $lines[] = 'Disallow: '.$disallow;
    }

    $lines[] = '';

    foreach (array_keys((array) config('seo.ai_bots', [])) as $bot) {
        $lines[] = 'User-agent: '.$bot;
        $lines[] = 'Allow: /';
        $lines[] = '';
    }

    $lines[] = '# Yapay zeka ajanları için yapılandırılmış özet:';
    $lines[] = '# '.url('/llms.txt');
    $lines[] = '';
    $lines[] = 'Sitemap: '.route('sitemap');
    $lines[] = '';

    return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('robots');

// Yönetici paneline giriş yapmış kullanıcılar için özel dosyalar (teklif fotoğrafları)
Route::get('/admin-files/teklif/{quoteRequest}/{index}', [AdminFileController::class, 'quotePhoto'])
    ->whereNumber('index')
    ->middleware('auth')
    ->name('admin.quote-photo');

// Panel PWA'sı: anlık bildirim aboneliği (yalnız giriş yapmış kullanıcı, kendi cihazı için).
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::post('/admin/push/subscription', [PushSubscriptionController::class, 'store'])->name('admin.push.store');
    Route::delete('/admin/push/subscription', [PushSubscriptionController::class, 'destroy'])->name('admin.push.destroy');
});

// Panelin "Ana Ekrana Ekle" bilgisi. Kapsam yalnız /admin: sitenin kendisi uygulama olmaz.
Route::get('/admin-manifest.webmanifest', function () {
    $name = site_name();

    return response()->json([
        'id' => '/admin',
        'name' => $name.' Yönetim',
        'short_name' => $name,
        'lang' => 'tr',
        'start_url' => '/admin',
        'scope' => '/admin',
        'display' => 'standalone',
        'background_color' => '#0f2a44',
        'theme_color' => '#0f2a44',
        'icons' => [
            ['src' => asset('images/pwa/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('images/pwa/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('images/pwa/maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
})->name('admin.manifest');

// IndexNow anahtar doğrulaması: /{anahtar}.txt yalnız yapılandırılmış anahtarla yanıt verir.
Route::get('/{indexNowKey}.txt', function (string $indexNowKey) {
    $key = app(IndexNow::class)->key();
    abort_unless($key && hash_equals($key, $indexNowKey), 404);

    return response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->where('indexNowKey', '[A-Fa-f0-9]{8,128}')->name('indexnow.key');

// RSS: yeni yazıların arama motorları ve okuyucular tarafından hızlı keşfi için.
Route::get('/blog/feed.xml', [BlogController::class, 'feed'])->name('blog.feed');

// Blog rotaları catch-all'dan ÖNCE gelmeli: /{slug} deseni "/blog" adresini de yakalar.
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/kategori/{category:slug}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/blog/{slug}', [BlogController::class, 'show'])
    ->where('slug', '[a-z0-9\-]+')
    ->name('blog.show');

// Kök dizin slug'ları: /hizmet-slug, /il-slug, /sayfa-slug ve /il-slug/ilce-slug
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '[a-z0-9\-]+')
    ->name('slug.show');

Route::get('/{province:slug}/{district}', [RegionController::class, 'district'])
    ->where(['province' => '[a-z0-9\-]+', 'district' => '[a-z0-9\-]+'])
    ->name('regions.district');
