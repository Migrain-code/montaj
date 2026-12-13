<?php

namespace App\Observers;

use App\Models\Blog;
use App\Models\Brand;
use App\Models\Page;
use App\Models\Project;
use App\Models\Redirect;
use App\Models\Service;
use App\Services\InternalLink\StoredLinkRewriter;
use App\Support\AutomationLog;
use App\Support\PathNormalizer;
use Illuminate\Database\Eloquent\Model;

/**
 * Adres (slug) değişince eski adresten yenisine kalıcı 301 açar.
 *
 * Neden: dizine girmiş bir adres değiştirildiğinde eski adres 404 döner; Google'daki
 * sıra ve dışarıdan gelen linkler boşa gider. SEO Merkezi "adreste yazım hatası" uyarısı
 * veriyor; kullanıcı adresi düzelttiğinde yönlendirmeyi elle açmayı unutmamalı — bu
 * yüzden kendiliğinden açılır.
 */
class SlugRedirectObserver
{
    public function updated(Model $model): void
    {
        if (! $model->wasChanged('slug') || blank($model->getOriginal('slug'))) {
            return;
        }

        $old = $this->path($model, (string) $model->getOriginal('slug'));
        $new = $this->path($model, (string) $model->slug);

        if ($old === null || $new === null || PathNormalizer::normalize($old) === PathNormalizer::normalize($new)) {
            return;
        }

        Redirect::updateOrCreate(
            ['from_hash' => PathNormalizer::hash($old)],
            [
                'from_path' => $old,
                'to_path' => $new,
                'status_code' => 301,
                'is_active' => true,
                'source' => Redirect::SOURCE_SLUG_CHANGE,
                'note' => class_basename($model).' #'.$model->getKey().' adresi değişti',
            ],
        );

        // Yeni adres daha önce başka yere yönlendiriliyorsa o kural artık yanlıştır: yeni
        // adres gerçek bir sayfa. (Yönlendirme yalnız 404'te çalışır ama ileride sayfa
        // kapanırsa eski kural kullanıcıyı ilgisiz bir yere atmasın.)
        Redirect::query()->where('from_hash', PathNormalizer::hash($new))->update(['is_active' => false]);

        // Site içindeki kayıtlı linkler de yeni adrese geçsin: 301'den geçmesinler.
        $links = app(StoredLinkRewriter::class)->rewrite($old, $new);

        AutomationLog::summary('redirect.slug_change', ['from' => $old, 'to' => $new, 'links' => $links], changed: true);
    }

    private function path(Model $model, string $slug): ?string
    {
        return match (true) {
            $model instanceof Blog => '/blog/'.$slug,
            $model instanceof Project => '/islerimiz/'.$slug,
            $model instanceof Service, $model instanceof Page => '/'.$slug,
            // Hizmet sayfasına bağlı marka kendi adresini kullanmaz; değişikliği önemsiz.
            $model instanceof Brand => $model->hasOwnPage() ? '/markalar/'.$slug : null,
            default => null,
        };
    }
}
