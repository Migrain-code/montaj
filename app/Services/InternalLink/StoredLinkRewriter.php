<?php

namespace App\Services\InternalLink;

use App\Models\InternalLinkRule;
use App\Models\Redirect;
use App\Support\PathNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Kayıtlı metinlerdeki iç linkleri, adresi değişen ya da birleştirilen sayfanın yeni
 * adresine çevirir.
 *
 * Neden: "ilgili sayfalar" paragrafı ve iç link kuralları adresi o günkü haliyle metne
 * yazar. Adres değişince bu linkler 301'den geçer; Google her geçişte biraz değer
 * kaybeder ve tarama bütçesi boşa gider. Yönlendirme kalır (dış linkler için), site içi
 * linkler doğrudan yeni adrese gider.
 *
 * Sorgu tabloya doğrudan yazar: model olayları (IndexNow, slug yönlendirmesi) ve
 * updated_at tetiklenmez — link düzeltmesi içerik değişikliği sayılmaz.
 */
class StoredLinkRewriter
{
    /** Tablo => link içerebilen metin sütunları. */
    private const COLUMNS = [
        'blogs' => ['body_html'],
        'services' => ['description'],
        'brands' => ['description', 'content'],
        'districts' => ['description', 'content'],
        'provinces' => ['description', 'content'],
        'pages' => ['content'],
        'projects' => ['summary', 'body'],
    ];

    /** Yalnız eski adresin artık sayfa olmadığı kesin olan yönlendirmeler. */
    private const SOURCES = [Redirect::SOURCE_SLUG_CHANGE, Redirect::SOURCE_DUPLICATE_MERGE];

    /** @return int değişen kayıt sayısı */
    public function rewrite(string $from, string $to): int
    {
        $from = PathNormalizer::normalize($from);
        $to = PathNormalizer::normalize($to);

        if ($from === '/' || $from === $to || preg_match('#^https?://#i', $to)) {
            return 0;
        }

        $host = preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST), '#');
        // href="/blog/eski", href="https://site/blog/eski/", href='/blog/eski?x#y' — ama
        // "/blog/eski-2" gibi daha uzun bir adres DEĞİL.
        $pattern = '#(href\s*=\s*["\'])(?:https?://(?:www\.)?'.$host.'(?::\d+)?)?'.preg_quote($from, '#').'/?(?=["\'?\#])#iu';
        $changed = 0;

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->where($column, 'like', '%'.$from.'%')->orderBy('id')
                    ->select(['id', $column])
                    ->each(function ($row) use ($table, $column, $pattern, $to, &$changed) {
                        $after = preg_replace($pattern, '${1}'.$to, (string) $row->{$column});

                        if ($after !== null && $after !== $row->{$column}) {
                            DB::table($table)->where('id', $row->id)->update([$column => $after]);
                            $changed++;
                        }
                    });
            }
        }

        $changed += InternalLinkRule::query()
            ->whereIn('target_url', [$from, $from.'/', url($from)])
            ->update(['target_url' => $to]);

        return $changed;
    }

    /** Tüm adres değişikliği / birleştirme yönlendirmeleri için (zincirler son hedefe). */
    public function rewriteAll(): int
    {
        return Redirect::query()->active()->whereIn('source', self::SOURCES)->get()
            ->sum(fn (Redirect $redirect) => $this->rewrite($redirect->from_path, $redirect->resolveTarget()));
    }
}
