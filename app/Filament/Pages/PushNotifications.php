<?php

namespace App\Filament\Pages;

use App\Services\WebPush\Vapid;
use App\Services\WebPush\WebPushSender;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Kullanıcının kendi cihazlarında anlık bildirimleri açıp kapattığı sayfa.
 *
 * Herkes (montajcı dahil) kullanır; menüde değil, sağ üstteki kullanıcı menüsünde ve
 * henüz cihaz eklememiş kişiye gösterge panelinde durur.
 */
class PushNotifications extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $slug = 'bildirimler';

    protected static ?string $title = 'Anlık bildirimler';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.push-notifications';

    public function getViewData(): array
    {
        $user = auth()->user();

        return [
            'vapidPublicKey' => app(Vapid::class)->publicKey(),
            'devices' => $user->pushSubscriptions()->latest('updated_at')->get(),
            'receives' => $user->isInstaller()
                ? ['Sana bir iş atandığında']
                : ['Siteden yeni teklif talebi geldiğinde'],
        ];
    }

    /** Test bildirimi: kuyruğa girmeden hemen gönderilir ki sonuç ekranda görülsün. */
    public function sendTest(?string $endpoint = null): void
    {
        $subscriptions = auth()->user()->pushSubscriptions()
            ->when($endpoint, fn ($q) => $q->where('endpoint', $endpoint))
            ->get();

        if ($subscriptions->isEmpty()) {
            Notification::make()->title('Bu cihaz kayıtlı değil')->body('Önce "Bu cihazda bildirimleri aç" düğmesine basın.')->warning()->send();

            return;
        }

        $sender = app(WebPushSender::class);
        $results = $subscriptions->map(fn ($subscription) => $sender->send($subscription, [
            'title' => 'Test bildirimi',
            'body' => 'Bildirimler bu cihazda çalışıyor. Yeni talep gelince böyle haber vereceğiz.',
            'url' => static::getUrl(),
            'tag' => 'test',
        ]))->countBy();

        if (($results[WebPushSender::SENT] ?? 0) > 0) {
            Notification::make()->title('Test bildirimi gönderildi')->body('Birkaç saniye içinde ekranda görünmeli.')->success()->send();

            return;
        }

        Notification::make()
            ->title('Bildirim gönderilemedi')
            ->body(($results[WebPushSender::EXPIRED] ?? 0) > 0
                ? 'Cihazın aboneliği geçersiz olmuş. Sayfayı yenileyip "Bu cihazda bildirimleri aç" düğmesine yeniden basın.'
                : 'Bildirim servisi isteği kabul etmedi. Birazdan tekrar deneyin; düzelmezse sistem kayıtlarına bakın.')
            ->danger()
            ->send();
    }

    /** Listeden cihaz kaldırma: yalnız kendi cihazları. */
    public function removeDevice(int $id): void
    {
        auth()->user()->pushSubscriptions()->whereKey($id)->delete();

        Notification::make()->title('Cihaz kaldırıldı')->body('O cihaza artık bildirim gitmeyecek.')->success()->send();
    }
}
