<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Testimonials\Pages\ManageTestimonials;
use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Models\District;
use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\NewTestimonialNotification;
use App\Rules\UniquePublicSlug;
use App\Support\SitemapUrls;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class TestimonialSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Ayşe K.',
            'rating' => 5,
            'district_id' => District::query()->where('slug', 'kapakli')->value('id'),
            'comment' => 'Yatak odası takımımızı söz verilen saatte gelip özenle kurdular.',
            'contact' => '0555 111 22 33',
            'consent' => '1',
        ];
    }

    private function user(UserRole $role, string $email): User
    {
        return User::create(['name' => $role->label(), 'email' => $email, 'password' => bcrypt('x'), 'role' => $role, 'is_active' => true]);
    }

    public function test_review_page_has_the_form_and_is_noindex_while_empty(): void
    {
        Testimonial::query()->delete();

        $this->get('/yorumlar')->assertOk()
            ->assertSee('Yorum Yazın')
            ->assertSee('name="consent"', false)
            ->assertSee('noindex, follow', false);

        $this->get('/')->assertOk()->assertSee(route('testimonials.index').'#yorum-yaz', false);
        $this->assertNotContains(route('testimonials.index'), array_column(SitemapUrls::all(), 'loc'));
    }

    public function test_a_submitted_review_waits_for_approval_and_admins_are_notified(): void
    {
        Notification::fake();
        $admin = $this->user(UserRole::SuperAdmin, 'sa@ornek.test');
        $staff = $this->user(UserRole::Personel, 'p@ornek.test');
        $installer = $this->user(UserRole::Montajci, 'm@ornek.test');

        $this->post('/yorumlar', $this->payload())
            ->assertRedirect(route('testimonials.index').'#yorum-yaz')
            ->assertSessionHas('review_sent');

        $review = Testimonial::query()->latest('id')->firstOrFail();
        $this->assertSame(Testimonial::SOURCE_SITE, $review->source);
        $this->assertFalse($review->is_active);
        $this->assertTrue($review->isPending());
        $this->assertSame('Kapaklı', $review->location);
        $this->assertSame('0555 111 22 33', $review->contact);

        // Onaylanmadan hiçbir yerde görünmez; iletişim bilgisi hiç yayınlanmaz.
        $this->get('/yorumlar')->assertDontSee('özenle kurdular')->assertDontSee('0555 111 22 33');
        $this->get('/')->assertDontSee('özenle kurdular');

        Notification::assertSentTo([$admin, $staff], NewTestimonialNotification::class);
        Notification::assertNotSentTo($installer, NewTestimonialNotification::class);
    }

    public function test_spam_is_rejected(): void
    {
        $this->travelTo(now()); // dakikalık sınıra takılmasın: her denemeyi ayrı dakikaya koy
        $this->travel(1)->minutes();
        $this->post('/yorumlar', $this->payload(['comment' => 'Harika hizmet, bizi de ziyaret edin: https://spam.example']))->assertSessionHasErrors('comment');
        $this->travel(1)->minutes();
        $this->post('/yorumlar', $this->payload(['website' => 'bot']))->assertSessionHasErrors('website');
        $this->travel(1)->minutes();
        $this->post('/yorumlar', $this->payload(['consent' => null]))->assertSessionHasErrors('consent');
        $this->travel(1)->minutes();
        $this->post('/yorumlar', $this->payload(['comment' => 'Çok iyi.']))->assertSessionHasErrors('comment');
        $this->travel(1)->minutes();
        $this->post('/yorumlar', $this->payload(['rating' => 9]))->assertSessionHasErrors('rating');

        $this->assertSame(0, Testimonial::query()->where('source', Testimonial::SOURCE_SITE)->count());
    }

    public function test_one_address_cannot_flood_the_form(): void
    {
        Notification::fake();

        for ($i = 0; $i < 3; $i++) {
            $this->post('/yorumlar', $this->payload())->assertRedirect();
        }

        $this->post('/yorumlar', $this->payload())->assertStatus(429);

        // Bir dakika sonra tekrar yazabilir; günlük sınır 10.
        $this->travel(61)->seconds();
        $this->post('/yorumlar', $this->payload())->assertRedirect();
    }

    public function test_panel_shows_pending_reviews_and_approving_publishes_them(): void
    {
        $review = Testimonial::create($this->payload() + ['location' => 'Kapaklı', 'is_active' => false, 'source' => Testimonial::SOURCE_SITE]);
        $this->actingAs($this->user(UserRole::SuperAdmin, 'sa@ornek.test'));

        $this->assertSame('1', TestimonialResource::getNavigationBadge());

        Livewire::test(ManageTestimonials::class)
            ->assertSet('activeTab', 'pending')
            ->assertCanSeeTableRecords([$review])
            ->callAction(TestAction::make('approve')->table($review));

        $review->refresh();
        $this->assertTrue($review->is_active);
        $this->assertNotNull($review->approved_at);
        $this->assertNull(TestimonialResource::getNavigationBadge());

        $this->get('/yorumlar')->assertOk()->assertSee('özenle kurdular')->assertDontSee('0555 111 22 33')->assertDontSee('noindex', false);
        $this->get('/')->assertSee('özenle kurdular');
        $this->assertContains(route('testimonials.index'), array_column(SitemapUrls::all(), 'loc'));
    }

    public function test_customer_rep_sees_reviews_but_cannot_approve(): void
    {
        $review = Testimonial::create($this->payload() + ['is_active' => false, 'source' => Testimonial::SOURCE_SITE]);
        $this->actingAs($this->user(UserRole::MusteriTemsilcisi, 'mt@ornek.test'));

        Livewire::test(ManageTestimonials::class)
            ->assertCanSeeTableRecords([$review])
            ->assertActionHidden(TestAction::make('approve')->table($review));
    }

    public function test_the_address_cannot_be_taken_by_a_page_slug(): void
    {
        $this->assertContains('yorumlar', UniquePublicSlug::RESERVED);
    }
}
