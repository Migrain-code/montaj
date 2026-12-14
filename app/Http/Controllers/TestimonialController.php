<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\StoreTestimonialRequest;
use App\Models\District;
use App\Models\Page;
use App\Models\Service;
use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\NewTestimonialNotification;
use App\Support\SchemaOrg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Müşteri yorumları sayfası ve yorum formu.
 *
 * Siteden gelen yorum ONAY BEKLER: panelde "Müşteri Yorumları → Onay bekleyen" sekmesine
 * düşer, onaylanınca yayınlanır. Sayfada Review/AggregateRating şeması YOKTUR: Google,
 * işletmenin kendi sitesinde topladığı yorumlar için yıldız göstermez ve bunu yanıltıcı
 * işaretleme sayabilir.
 */
class TestimonialController extends Controller
{
    public function index(): View
    {
        $testimonials = Testimonial::query()->active()->with('service:id,title')->ordered()->paginate(12);

        return view('testimonials.index', [
            'testimonials' => $testimonials,
            'districts' => District::query()->active()
                ->whereHas('province', fn ($q) => $q->where('is_active', true))
                ->orderBy('name')->get(['id', 'name']),
            'services' => Service::query()->active()->ordered()->get(['id', 'title']),
            'kvkkPage' => Page::query()->active()->where('slug', 'like', '%kvkk%')->first(['id', 'title', 'slug']),
            'metaTitle' => 'Müşteri Yorumları',
            'metaDescription' => "Çerkezköy, Kapaklı, Çorlu ve Saray'da mobilya montajı yaptığımız müşterilerin yorumları. Bizimle çalıştıysanız siz de deneyiminizi yazın.",
            'canonical' => route('testimonials.index'),
            // Yorumsuz (ya da 2. sayfa) liste "ince içerik" sayılır.
            'robots' => $testimonials->isEmpty() || $testimonials->currentPage() > 1 ? 'noindex, follow' : null,
            'jsonLd' => [SchemaOrg::breadcrumbs([
                ['name' => 'Ana Sayfa', 'url' => url('/')],
                ['name' => 'Müşteri Yorumları', 'url' => route('testimonials.index')],
            ])],
        ]);
    }

    public function store(StoreTestimonialRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $testimonial = Testimonial::query()->create([
            'name' => $data['name'],
            'location' => isset($data['district_id']) ? District::query()->whereKey($data['district_id'])->value('name') : null,
            'service_id' => $data['service_id'] ?? null,
            'rating' => (int) $data['rating'],
            'comment' => $data['comment'],
            'contact' => $data['contact'] ?? null,
            'is_active' => false,
            'source' => Testimonial::SOURCE_SITE,
            'ip' => $request->ip(),
            'sort_order' => 0,
        ]);

        try {
            $recipients = User::query()->where('is_active', true)->whereIn('role', [UserRole::SuperAdmin, UserRole::Personel])->get();
            Notification::send($recipients, new NewTestimonialNotification($testimonial));
        } catch (\Throwable $e) {
            Log::warning('Yorum bildirimi kuyruğa alınamadı: '.$e->getMessage(), ['testimonial_id' => $testimonial->getKey()]);
        }

        return redirect()->to(route('testimonials.index').'#yorum-yaz')->with('review_sent', true);
    }
}
