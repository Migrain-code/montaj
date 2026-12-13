<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\District;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Support\ServiceArea;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Hizmet bölgesi yalnız Tekirdağ ilçeleri; kısa Google açıklamaları elle yazıldı; iş
 * sayfasının anlatımı panelden yapay zekâyla üretilebilir.
 */
class ServiceAreaAndProjectWriterTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    // ---------- Hizmet bölgesi ----------

    public function test_old_three_province_phrases_become_the_district_list_with_correct_suffixes(): void
    {
        $cases = [
            "Tekirdağ, Edirne ve Kırklareli'nin tüm ilçelerine geliyoruz." => "Tekirdağ'ın Çerkezköy, Kapaklı, Çorlu ve Saray ilçelerine geliyoruz.",
            "Tekirdağ, Edirne ve Kırklareli'nde bağımsız montaj" => "Çerkezköy, Kapaklı, Çorlu ve Saray'da bağımsız montaj",
            'Tekirdağ, Edirne veya Kırklareli’deki ekibimiz' => "Çerkezköy, Kapaklı, Çorlu veya Saray'daki ekibimiz",
            'Tekirdağ, Edirne ve Kırklareli illerinde hizmet' => 'Çerkezköy, Kapaklı, Çorlu ve Saray ilçelerinde hizmet',
            "Tekirdağ, Edirne ve Kırklareli'ne geliyoruz" => "Çerkezköy, Kapaklı, Çorlu ve Saray'a geliyoruz",
            'Tekirdağ, Edirne ve Kırklareli&#039;nin tüm ilçeleri.' => "Tekirdağ'ın Çerkezköy, Kapaklı, Çorlu ve Saray ilçeleri.",
            '<a href="/tekirdag" class="internal-link">Tekirdağ</a>, Edirne ve Kırklareli genelinde' => 'Çerkezköy, Kapaklı, Çorlu ve Saray genelinde',
            'Tekirdağ · Edirne · Kırklareli' => 'Çerkezköy · Kapaklı · Çorlu · Saray',
            'Malkara, Edirne-Keşan yoluna yakın bir ilçe.' => 'Malkara, Edirne-Keşan yoluna yakın bir ilçe.',
        ];

        foreach ($cases as $before => $after) {
            $this->assertSame($after, ServiceArea::fixText($before), $before);
        }

        $this->assertSame('Genç Odası Montajı | Tekirdağ', ServiceArea::fixText('Genç Odası Montajı | Tekirdağ, Edirne, Kırklareli', true));
    }

    public function test_stored_texts_are_rewritten_but_the_other_provinces_own_pages_are_not(): void
    {
        $edirne = DB::table('provinces')->where('slug', 'edirne')->value('content');

        (require database_path('migrations/2026_12_13_000007_limit_service_area_to_tekirdag_districts.php'))->up();

        foreach (['settings' => 'value', 'services' => 'meta_description', 'brands' => 'content', 'faqs' => 'answer', 'features' => 'description'] as $table => $column) {
            $this->assertSame(0, DB::table($table)->where($column, 'like', '%Kırklareli%')->count(), "{$table}.{$column}");
        }

        $this->assertSame('Çerkezköy, Kapaklı, Çorlu ve Saray', Setting::get('service_area_text'));
        $this->assertSame($edirne, DB::table('provinces')->where('slug', 'edirne')->value('content'));
        // İl kartları (test verisinde Edirne/Kırklareli açık) değil, eski ifade aranır.
        $this->get('/')->assertOk()->assertDontSee('Edirne ve Kırklareli', false)->assertDontSee('Edirne ve Kırklareli&#039;', false);
        $this->get('/sss')->assertOk()->assertDontSee('Keşan başta olmak üzere');
    }

    // ---------- Kısa açıklamalar ----------

    public function test_short_descriptions_are_written_and_good_ones_are_kept(): void
    {
        $category = BlogCategory::query()->firstOrFail();
        $short = Blog::create(['blog_category_id' => $category->id, 'title' => 'Mobilya duvara nasıl sabitlenir?', 'slug' => 'mobilya-duvara-nasil-sabitlenir',
            'body_html' => '<p>x</p>', 'status' => Blog::STATUS_PUBLISHED, 'publish_at' => now()->subDay(), 'meta_description' => 'Kısa açıklama.']);
        $good = str_repeat('Elle yazılmış uzun ve düzgün bir açıklama. ', 3);
        $kept = Blog::create(['blog_category_id' => $category->id, 'title' => 'Ofis taşıma', 'slug' => 'ofis-tasima-kontrol-listesi',
            'body_html' => '<p>x</p>', 'status' => Blog::STATUS_PUBLISHED, 'publish_at' => now()->subDay(), 'meta_description' => $good]);

        (require database_path('migrations/2026_12_13_000008_write_short_meta_descriptions.php'))->up();

        $this->assertStringStartsWith('Mobilya duvara nasıl sabitlenir? Hangi mobilyalar', $short->fresh()->meta_description);
        $this->assertSame($good, $kept->fresh()->meta_description);
        $this->assertGreaterThanOrEqual(130, mb_strlen((string) District::query()->where('slug', 'kapakli')->value('meta_description')));
    }

    public function test_descriptions_just_under_the_ideal_length_are_lengthened_and_long_title_shortened(): void
    {
        $category = BlogCategory::query()->firstOrFail();
        $shortish = Blog::create(['blog_category_id' => $category->id, 'title' => 'Çorlu IKEA', 'slug' => 'corlu-ikea-montaji', 'body_html' => '<p>x</p>',
            'status' => Blog::STATUS_PUBLISHED, 'publish_at' => now()->subDay(), 'meta_description' => str_repeat('a', 118)]);
        $good = str_repeat('b', 140);
        $kept = Blog::create(['blog_category_id' => $category->id, 'title' => 'Saray baza', 'slug' => 'saray-ikea-baza-montaji', 'body_html' => '<p>x</p>',
            'status' => Blog::STATUS_PUBLISHED, 'publish_at' => now()->subDay(), 'meta_description' => $good]);
        $long = Blog::create(['blog_category_id' => $category->id, 'title' => 'x', 'slug' => 'saray-ikea-montaji', 'body_html' => '<p>x</p>',
            'status' => Blog::STATUS_PUBLISHED, 'publish_at' => now()->subDay(), 'meta_title' => "Saray'da IKEA Kitaplık Montajı İçin Gerekli Malzemeler"]);

        (require database_path('migrations/2026_12_13_000009_lengthen_remaining_meta_descriptions.php'))->up();

        $this->assertStringStartsWith("Çorlu'da IKEA mobilya montajı:", $shortish->fresh()->meta_description);
        $this->assertSame($good, $kept->fresh()->meta_description);
        $this->assertSame("Saray'da IKEA Kitaplık Montajı Malzemeleri", $long->fresh()->meta_title);
    }

    // ---------- İş anlatımı: AI ile üret ----------

    private function project(array $attributes = []): Project
    {
        return Project::create($attributes + [
            'title' => 'Almila genç odası montajı',
            'slug' => 'almila-genc-odasi-montaji',
            'summary' => 'Kutularda gelen takım: aynalı gardırop, kitaplık ve bazalı karyola. Gardırop duvara sabitlendi.',
            'items' => ['Aynalı gardırop', 'Kitaplık'],
            'district_id' => District::query()->where('slug', 'kapakli')->value('id'),
            'is_active' => true,
        ]);
    }

    private function admin(): User
    {
        return User::create(['name' => 'Yönetici', 'email' => 'admin@ornek.test', 'password' => bcrypt('x'), 'role' => UserRole::SuperAdmin]);
    }

    public function test_ai_button_writes_the_story_from_title_and_summary(): void
    {
        config(['seo.ai.api_key' => 'test-key', 'seo.ai.base_url' => 'https://openrouter.ai/api/v1', 'seo.ai.model' => 'test/model']);
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'body_html' => '<p>'.str_repeat('Kapaklı\'da kutularda gelen takımı kurduk. ', 20).'</p><h2>Aynalı gardırop</h2><p><a href="https://x.test">Gardırobu</a> duvara sabitledik.</p>',
            'meta_description' => "Kapaklı'da Almila genç odası montajı: aynalı gardırop, kitaplık ve bazalı karyola kurulumu, gardırop duvara sabitlendi. Öncesi ve sonrası fotoğraflar.",
        ], JSON_UNESCAPED_UNICODE)]]]])]);

        $project = $this->project();
        $this->actingAs($this->admin());

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->callAction(TestAction::make('aiWrite')->schemaComponent('body'))
            ->assertHasNoErrors()
            ->call('save');

        $project->refresh();
        $this->assertStringContainsString('<h2>Aynalı gardırop</h2>', $project->body);
        $this->assertStringNotContainsString('<a ', $project->body, 'yapay zekânın linkleri sökülür');
        $this->assertStringStartsWith("Kapaklı'da Almila genç odası montajı", (string) $project->meta_description);

        Http::assertSent(function (Request $request) {
            $prompt = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            return str_contains($prompt, 'Gardırop duvara sabitlendi') && str_contains($prompt, 'İLÇE: Kapaklı') && str_contains($prompt, 'UYDURMA');
        });
    }

    public function test_ai_button_needs_a_summary_and_is_hidden_without_a_key(): void
    {
        config(['seo.ai.api_key' => 'test-key', 'seo.ai.base_url' => 'https://openrouter.ai/api/v1', 'seo.ai.model' => 'test/model']);
        Http::fake();
        $project = $this->project(['summary' => null]);
        $this->actingAs($this->admin());

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->callAction(TestAction::make('aiWrite')->schemaComponent('body'))
            ->assertNotified('Metin üretilemedi');
        Http::assertNothingSent();

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])->assertSee('AI ile üret');

        config(['seo.ai.api_key' => null]);
        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])->assertDontSee('AI ile üret');
    }
}
