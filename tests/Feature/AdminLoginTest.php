<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login as PanelLogin;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_seeded_admin_password_is_valid(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('password', $admin->password), 'seed edilen yönetici parolası "password" olmalı');
    }

    public function test_seeded_admin_can_log_in_through_the_login_form(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Login::class)
            ->fillForm(['email' => 'admin@example.com', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticated();
    }

    public function test_wrong_password_is_rejected(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Login::class)
            ->fillForm(['email' => 'admin@example.com', 'password' => 'yanlis-parola'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_panel_keeps_the_user_signed_in_for_six_months(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertSame(PanelLogin::class, Filament::getPanel('admin')->getLoginRouteAction());

        Livewire::test(PanelLogin::class)
            ->assertFormSet(['remember' => true])
            ->fillForm(['email' => 'admin@example.com', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticated();
        $this->assertNotEmpty(User::where('email', 'admin@example.com')->value('remember_token'), '"Beni hatırla" çerezi verilmeli');
        $cookie = cookie()->queued(Auth::guard('web')->getRecallerName());
        $this->assertNotNull($cookie, '"Beni hatırla" çerezi gönderilmeli');
        $this->assertEqualsWithDelta(now()->addDays(180)->getTimestamp(), $cookie->getExpiresTime(), 120);
    }
}
