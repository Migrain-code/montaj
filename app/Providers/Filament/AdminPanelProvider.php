<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\PushNotifications;
use App\Filament\Widgets\LatestQuoteRequestsWidget;
use App\Filament\Widgets\QuoteStatsWidget;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login(Login::class)
            ->brandName(fn () => site_name().' · Yönetim')
            ->colors([
                'primary' => Color::Orange,
                'gray' => Color::Slate,
            ])
            ->navigationGroups([
                'İçerik',
                'Bölgeler',
                'Talepler',
                'Ayarlar',
            ])
            ->sidebarCollapsibleOnDesktop()
            // Zil: yeni talep ve iş atama bildirimleri burada da listelenir.
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->userMenuItems([
                Action::make('push-notifications')
                    ->label('Anlık bildirimler')
                    ->icon('heroicon-o-bell-alert')
                    ->url(fn (): string => PushNotifications::getUrl()),
            ])
            // PWA: ana ekrana eklenebilir panel ve anlık bildirim (public/admin-sw.js).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.partials.pwa-head'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => '<script src="'.asset('js/admin-push.js').'?v='.@filemtime(public_path('js/admin-push.js')).'"></script>')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            // SEO Merkezi: SEO, AI ve blog araçları tek menü öğesinde, üst buton şeridiyle.
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                QuoteStatsWidget::class,
                LatestQuoteRequestsWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
