<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\QuoteRequests\Pages\ListQuoteRequests;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuoteRequestCardsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(UserRole $role): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $role->value.'@ornek.test',
            'password' => 'parola1234',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function quote(array $attributes = []): QuoteRequest
    {
        return QuoteRequest::create(array_merge([
            'name' => 'Ayşe Müşteri', 'phone' => '0532 111 22 33', 'kvkk_accepted' => true,
            'status' => QuoteRequest::STATUS_NEW, 'message' => '3 kapaklı gardırop',
            'photos' => ['quotes/a.webp', 'quotes/b.webp'],
        ], $attributes))->refresh();
    }

    public function test_cards_show_the_essentials_and_open_the_quote(): void
    {
        $quote = $this->quote();
        $this->actingAs($this->user(UserRole::SuperAdmin));

        Livewire::test(ListQuoteRequests::class)
            ->assertCanSeeTableRecords([$quote])
            ->assertSee('Ayşe Müşteri')
            ->assertSee('Yeni')
            ->assertSee('3 kapaklı gardırop')
            ->assertSee('2 foto')
            ->assertSee('Montajcı atanmadı')
            ->assertSee('tel:+905321112233', false)
            ->assertSee(QuoteRequestResource::getUrl('view', ['record' => $quote]), false);
    }

    public function test_status_button_saves_the_new_status(): void
    {
        $quote = $this->quote();
        $this->actingAs($this->user(UserRole::Personel));

        Livewire::test(ListQuoteRequests::class)
            ->callAction(TestAction::make('status')->table($quote), data: ['status' => QuoteRequest::STATUS_SCHEDULED])
            ->assertHasNoFormErrors();

        $this->assertSame(QuoteRequest::STATUS_SCHEDULED, $quote->refresh()->status);
    }

    public function test_installer_sees_only_own_cards_without_assign_button(): void
    {
        $installer = $this->user(UserRole::Montajci);
        $mine = $this->quote(['name' => 'Benim işim', 'assigned_to' => $installer->id]);
        $other = $this->quote(['name' => 'Başkasının işi']);
        $this->actingAs($installer);

        Livewire::test(ListQuoteRequests::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other])
            ->assertActionVisible(TestAction::make('status')->table($mine))
            ->assertActionHidden(TestAction::make('assign')->table($mine));
    }
}
