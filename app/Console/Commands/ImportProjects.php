<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\District;
use App\Models\Project;
use App\Models\Service;
use App\Services\Ai\ContentSanitizer;
use App\Support\AutomationLog;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

/**
 * FTP ile bırakılan iş dosyalarını "İşlerimiz"e ekler.
 *
 * Terminal ve panel olmadan iş eklemenin yolu: görseller
 *   storage/app/public/projects/{slug}/
 * altına, iş bilgisi
 *   storage/app/private/project-imports/{slug}.json
 * olarak yüklenir. Komut her dakika koşar (routes/console.php).
 *
 * Kurallar:
 * - Yalnız ".json" uzantılı dosyalar okunur. Yükleyen önce ".json.part" adıyla yükleyip
 *   sonra yeniden adlandırmalıdır; yarım yüklenmiş dosya okunmaz.
 * - Var olan iş (aynı slug) DEĞİŞTİRİLMEZ: panelde yapılan düzeltme ezilmez.
 * - Bilinmeyen ilçe, marka veya hizmet adı, eksik görsel ya da geçersiz alan işi reddeder.
 *   Sessizce boş bırakmak yanlış bağlantıyı gizlerdi.
 * - Sonuç, dosyanın kendisine yazılarak done/ ya da failed/ klasörüne taşınır; yükleyen
 *   sonucu oradan okur.
 */
class ImportProjects extends Command
{
    public const DIRECTORY = 'project-imports';

    protected $signature = 'projects:import';

    protected $description = 'FTP ile yüklenen iş dosyalarını (project-imports/*.json) İşlerimiz\'e ekler';

    public function handle(ContentSanitizer $sanitizer): int
    {
        $disk = Storage::disk('local');

        $files = collect($disk->files(self::DIRECTORY))
            ->filter(fn (string $path) => str_ends_with($path, '.json'))
            ->sort()
            ->values();

        if ($files->isEmpty()) {
            AutomationLog::summary('projects.import', ['imported' => 0], reasons: ['nothing_due']);

            return self::SUCCESS;
        }

        $imported = [];
        $errors = [];

        foreach ($files as $path) {
            $data = json_decode((string) $disk->get($path), true);

            try {
                if (! is_array($data)) {
                    throw new RuntimeException('Dosya geçerli JSON değil.');
                }

                $project = $this->import($data, $sanitizer);

                $this->finish($disk, $path, 'done', ($data ?? []) + ['result' => [
                    'status' => 'imported',
                    'project_id' => $project->getKey(),
                    'url' => $project->url,
                    'imported_at' => now()->toIso8601String(),
                ]]);

                $imported[] = $project->slug;
                $this->info('Eklendi: '.$project->url);
            } catch (Throwable $e) {
                $this->finish($disk, $path, 'failed', (is_array($data) ? $data : []) + ['result' => [
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                    'failed_at' => now()->toIso8601String(),
                ]]);

                $errors[] = basename($path).': '.$e->getMessage();
                $this->error('Reddedildi: '.basename($path).' — '.$e->getMessage());
            }
        }

        AutomationLog::summary('projects.import', [
            'imported' => count($imported),
            'slugs' => $imported,
        ], errors: $errors, changed: $imported !== []);

        return $errors === [] ? self::SUCCESS : self::FAILURE;
    }

    private function import(array $data, ContentSanitizer $sanitizer): Project
    {
        $validator = Validator::make($data, [
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('projects', 'slug')],
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string'],
            'items' => ['nullable', 'array'],
            'items.*' => ['string', 'max:100'],
            'district' => ['nullable', 'string', 'regex:/^[a-z0-9\-]+\/[a-z0-9\-]+$/'],
            'brand' => ['nullable', 'string', 'max:120'],
            'service' => ['nullable', 'string', 'max:120'],
            'completed_at' => ['nullable', 'date_format:Y-m-d'],
            'meta_title' => ['nullable', 'string', 'max:60'],
            'meta_description' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
            'images' => ['required', 'array', 'min:1', 'max:30'],
            'images.*.file' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9\-]*\.(webp|jpg|jpeg|png)$/'],
            'images.*.kind' => ['required', Rule::in(array_keys(Project::KINDS))],
            'images.*.alt' => ['required', 'string', 'max:150'],
            'images.*.caption' => ['nullable', 'string', 'max:150'],
        ], [
            'slug.unique' => 'Bu slug ile bir iş zaten var; var olan iş değiştirilmez.',
        ]);

        if ($validator->fails()) {
            throw new RuntimeException(implode(' ', $validator->errors()->all()));
        }

        $slug = $data['slug'];

        $images = collect($data['images'])->map(function (array $image) use ($slug) {
            $path = 'projects/'.$slug.'/'.$image['file'];

            if (! Storage::disk('public')->exists($path)) {
                throw new RuntimeException('Görsel sunucuda yok: storage/app/public/'.$path);
            }

            return [
                'path' => $path,
                'kind' => $image['kind'],
                'alt' => $image['alt'],
                'caption' => $image['caption'] ?? null,
            ];
        })->all();

        $body = $sanitizer->bodyHtml($data['body']);

        if (trim(strip_tags($body)) === '') {
            throw new RuntimeException('Anlatım (body) temizlendikten sonra boş kaldı.');
        }

        return Project::query()->create([
            'slug' => $slug,
            'title' => $data['title'],
            'summary' => $data['summary'],
            'body' => $body,
            'items' => array_values($data['items'] ?? []),
            'images' => $images,
            'district_id' => $this->districtId($data['district'] ?? null),
            'brand_id' => $this->lookup(Brand::class, $data['brand'] ?? null, 'Marka'),
            'service_id' => $this->lookup(Service::class, $data['service'] ?? null, 'Hizmet'),
            'completed_at' => $data['completed_at'] ?? null,
            'meta_title' => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => 0,
        ]);
    }

    /** "tekirdag/cerkezkoy" → ilçe kimliği. İlçe adları farklı illerde tekrar edebilir. */
    private function districtId(?string $path): ?int
    {
        if (blank($path)) {
            return null;
        }

        [$province, $district] = explode('/', $path, 2);

        $id = District::query()
            ->where('slug', $district)
            ->whereHas('province', fn ($q) => $q->where('slug', $province))
            ->value('id');

        if (! $id) {
            throw new RuntimeException("İlçe bulunamadı: {$path}");
        }

        return $id;
    }

    /** @param  class-string<Model>  $model */
    private function lookup(string $model, ?string $slug, string $label): ?int
    {
        if (blank($slug)) {
            return null;
        }

        $id = $model::query()->where('slug', $slug)->value('id');

        if (! $id) {
            throw new RuntimeException("{$label} bulunamadı: {$slug}");
        }

        return $id;
    }

    private function finish(Filesystem $disk, string $path, string $folder, array $data): void
    {
        $target = self::DIRECTORY.'/'.$folder.'/'.now()->format('Ymd-His').'-'.basename($path);

        $disk->put($target, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $disk->delete($path);
    }
}
