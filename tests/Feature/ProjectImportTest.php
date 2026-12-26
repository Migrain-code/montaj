<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\District;
use App\Models\Project;
use App\Models\Service;
use App\Support\Console\CommandCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FTP ile bırakılan iş dosyaları (project-imports/*.json) İşlerimiz'e eklenir.
 */
class ProjectImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    private function manifest(array $overrides = []): array
    {
        $district = District::query()->with('province')->first();

        return array_replace([
            'slug' => 'istikbal-gardirop-montaji',
            'title' => 'İstikbal gardırop montajı',
            'summary' => 'Kutularda gelen üç kapaklı gardırobun montajı.',
            'body' => '<p>Gardırobu kurduk ve kapaklarını hizaladık.</p><script>alert(1)</script>',
            'items' => ['Üç kapaklı gardırop'],
            'district' => $district->province->slug.'/'.$district->slug,
            'brand' => Brand::query()->value('slug'),
            'service' => Service::query()->value('slug'),
            'completed_at' => '2026-12-24',
            'meta_description' => 'Üç kapaklı gardırop montajı.',
            'images' => [
                ['file' => '01-oncesi.webp', 'kind' => 'before', 'alt' => 'Montaj öncesi kutular'],
                ['file' => '02-sonrasi.webp', 'kind' => 'after', 'alt' => 'Kurulmuş gardırop', 'caption' => 'Montaj tamam'],
            ],
        ], $overrides);
    }

    private function drop(array $manifest, ?string $name = null, bool $withImages = true): void
    {
        if ($withImages) {
            foreach ($manifest['images'] as $image) {
                Storage::disk('public')->put('projects/'.$manifest['slug'].'/'.$image['file'], 'x');
            }
        }

        Storage::disk('local')->put('project-imports/'.($name ?? $manifest['slug'].'.json'), json_encode($manifest));
    }

    private function outcome(string $folder): array
    {
        $files = Storage::disk('local')->files('project-imports/'.$folder);
        $this->assertCount(1, $files, "{$folder}/ altında tek sonuç dosyası bekleniyordu");

        return json_decode(Storage::disk('local')->get($files[0]), true);
    }

    public function test_manifest_creates_a_linked_published_project(): void
    {
        $manifest = $this->manifest();
        $this->drop($manifest);

        $this->artisan('projects:import')->assertSuccessful();

        $project = Project::query()->where('slug', 'istikbal-gardirop-montaji')->firstOrFail();
        $this->assertTrue($project->is_active);
        $this->assertNotNull($project->district_id);
        $this->assertNotNull($project->brand_id);
        $this->assertNotNull($project->service_id);
        $this->assertSame('projects/istikbal-gardirop-montaji/02-sonrasi.webp', $project->cover()['path']);
        $this->assertStringNotContainsString('<script', $project->body);

        $result = $this->outcome('done');
        $this->assertSame('imported', $result['result']['status']);
        $this->assertSame($project->url, $result['result']['url']);
        $this->assertSame([], Storage::disk('local')->files('project-imports'));

        $this->get('/islerimiz/istikbal-gardirop-montaji')->assertOk()->assertSee('İstikbal gardırop montajı');
    }

    public function test_partial_uploads_are_ignored(): void
    {
        $this->drop($this->manifest(), 'istikbal-gardirop-montaji.json.part');

        $this->artisan('projects:import')->assertSuccessful();

        $this->assertSame(0, Project::query()->where('slug', 'istikbal-gardirop-montaji')->count());
        Storage::disk('local')->assertExists('project-imports/istikbal-gardirop-montaji.json.part');
    }

    public function test_missing_image_rejects_the_project(): void
    {
        $this->drop($this->manifest(), withImages: false);

        $this->artisan('projects:import')->assertFailed();

        $this->assertSame(0, Project::query()->where('slug', 'istikbal-gardirop-montaji')->count());
        $this->assertStringContainsString('Görsel sunucuda yok', $this->outcome('failed')['result']['error']);
    }

    public function test_unknown_links_reject_instead_of_silently_dropping(): void
    {
        foreach (['district' => 'tekirdag/olmayan-ilce', 'brand' => 'olmayan-marka', 'service' => 'olmayan-hizmet'] as $field => $value) {
            Storage::fake('local');
            $this->drop($this->manifest([$field => $value]));

            $this->artisan('projects:import')->assertFailed();

            $this->assertStringContainsString('bulunamadı', $this->outcome('failed')['result']['error'], $field);
        }

        $this->assertSame(0, Project::query()->where('slug', 'istikbal-gardirop-montaji')->count());
    }

    public function test_existing_project_is_never_overwritten(): void
    {
        $this->drop($this->manifest());
        $this->artisan('projects:import')->assertSuccessful();

        Storage::fake('local');
        $this->drop($this->manifest(['title' => 'Değişmiş başlık']));
        $this->artisan('projects:import')->assertFailed();

        $this->assertSame('İstikbal gardırop montajı', Project::query()->where('slug', 'istikbal-gardirop-montaji')->value('title'));
        $this->assertStringContainsString('zaten var', $this->outcome('failed')['result']['error']);
    }

    public function test_one_bad_file_does_not_block_the_others(): void
    {
        Storage::disk('local')->put('project-imports/a-bozuk.json', '{bozuk');
        $this->drop($this->manifest());

        $this->artisan('projects:import')->assertFailed();

        $this->assertSame(1, Project::query()->where('slug', 'istikbal-gardirop-montaji')->count());
        $this->assertCount(1, Storage::disk('local')->files('project-imports/failed'));
        $this->assertCount(1, Storage::disk('local')->files('project-imports/done'));
    }

    public function test_unsafe_image_names_are_rejected(): void
    {
        $manifest = $this->manifest();
        $manifest['images'][0]['file'] = '../../../.env';
        Storage::disk('local')->put('project-imports/x.json', json_encode($manifest));

        $this->artisan('projects:import')->assertFailed();

        $this->assertSame(0, Project::query()->where('slug', 'istikbal-gardirop-montaji')->count());
    }

    public function test_command_is_in_the_panel_catalog_and_scheduled(): void
    {
        $this->assertSame('projects:import', CommandCatalog::all()['projects-import']['command']);

        $this->artisan('schedule:list')->expectsOutputToContain('projects:import');
    }
}
