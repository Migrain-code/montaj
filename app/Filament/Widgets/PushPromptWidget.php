<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\PushNotifications;
use Filament\Widgets\Widget;

/** Henüz hiçbir cihazda bildirim açmamış kullanıcıya gösterge panelinde hatırlatma. */
class PushPromptWidget extends Widget
{
    protected static ?int $sort = 0;

    // Hemen görünsün: geç yüklenirse sayfa açılışında boş kutu titrer.
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.push-prompt';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->pushSubscriptions()->exists();
    }

    protected function getViewData(): array
    {
        return [
            'headline' => auth()->user()->isInstaller()
                ? 'Sana iş atandığında telefonuna bildirim gelsin.'
                : 'Yeni teklif talebi gelince telefonunuza bildirim gelsin.',
            'url' => PushNotifications::getUrl(),
        ];
    }
}
