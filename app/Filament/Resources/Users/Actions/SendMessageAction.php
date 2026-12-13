<?php

namespace App\Filament\Resources\Users\Actions;

use App\Models\User;
use App\Notifications\AdminMessageNotification;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as Notifier;

/**
 * Süper yöneticinin istediği kişilere elle bildirim göndermesi.
 *
 * Üç yerden açılır: sayfanın üstündeki düğme (kişi seçerek ya da herkese), satırdaki
 * düğme (o kişiye) ve toplu işlem (seçilenlere). Kullanıcılar sayfası zaten yalnız süper
 * yöneticiye açık; yine de her düğme ayrıca kontrol eder.
 */
class SendMessageAction
{
    /** Üstteki düğme: alıcıları formda seçer. */
    public static function header(): Action
    {
        return Action::make('sendMessage')
            ->label('Bildirim gönder')
            ->icon('heroicon-o-megaphone')
            ->color('gray')
            ->visible(fn () => auth()->user()?->isSuperAdmin() ?? false)
            ->modalHeading('Bildirim gönder')
            ->modalSubmitActionLabel('Gönder')
            ->schema([
                Toggle::make('everyone')->label('Tüm aktif kullanıcılara')->live(),
                Select::make('recipients')->label('Kime')
                    ->multiple()
                    ->options(fn () => self::recipientOptions())
                    ->hidden(fn (Get $get) => (bool) $get('everyone'))
                    ->required(fn (Get $get) => ! $get('everyone'))
                    ->native(false),
                ...self::messageFields(),
            ])
            ->action(function (array $data) {
                $users = $data['everyone'] ?? false
                    ? User::query()->active()->get()
                    : User::query()->active()->whereKey($data['recipients'] ?? [])->get();

                self::send($users, $data);
            });
    }

    /** Satırdaki düğme: yalnız o kişiye. */
    public static function row(): Action
    {
        return Action::make('sendMessageTo')
            ->label('Bildirim')
            ->icon('heroicon-o-megaphone')
            ->color('gray')
            ->visible(fn (User $record) => (auth()->user()?->isSuperAdmin() ?? false) && $record->is_active)
            ->modalHeading(fn (User $record) => $record->name.' kişisine bildirim')
            ->modalSubmitActionLabel('Gönder')
            ->schema(self::messageFields())
            ->action(fn (User $record, array $data) => self::send(collect([$record]), $data));
    }

    /** Toplu işlem: tabloda seçilenlere. */
    public static function bulk(): BulkAction
    {
        return BulkAction::make('sendMessageBulk')
            ->label('Seçilenlere bildirim gönder')
            ->icon('heroicon-o-megaphone')
            ->visible(fn () => auth()->user()?->isSuperAdmin() ?? false)
            ->modalHeading('Seçilenlere bildirim gönder')
            ->modalSubmitActionLabel('Gönder')
            ->schema(self::messageFields())
            ->action(fn ($records, array $data) => self::send($records->where('is_active', true), $data))
            ->deselectRecordsAfterCompletion();
    }

    private static function messageFields(): array
    {
        return [
            TextInput::make('title')->label('Başlık')->required()->maxLength(80)
                ->placeholder('Örn: Yarın sabah toplantı'),
            Textarea::make('body')->label('Mesaj')->required()->maxLength(300)->rows(3)
                ->helperText('Kilit ekranında herkesin görebileceği yerde çıkar. Müşterinin adını, telefonunu ya da adresini yazmayın.'),
            TextInput::make('url')->label('Dokununca açılacak sayfa (isteğe bağlı)')
                ->placeholder('/admin/quote-requests/15')
                ->helperText('Yalnız bu sitenin bir sayfası. Boş bırakılırsa panel açılır.')
                ->maxLength(300),
        ];
    }

    /** @return array<int, string> */
    private static function recipientOptions(): array
    {
        return User::query()->active()->withCount('pushSubscriptions')->ordered()->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->name.' · '.$user->role_label
                .($user->push_subscriptions_count > 0 ? '' : ' (bildirimi açık cihazı yok)')])
            ->all();
    }

    private static function send(Collection $users, array $data): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        if ($users->isEmpty()) {
            Notification::make()->title('Gönderilecek aktif kullanıcı yok')->warning()->send();

            return;
        }

        Notifier::send($users, new AdminMessageNotification(
            trim($data['title']),
            trim($data['body']),
            AdminMessageNotification::normalizeUrl($data['url'] ?? null),
            auth()->user()->name,
        ));

        $withoutDevice = $users->filter(fn (User $user) => ! $user->pushSubscriptions()->exists())->pluck('name');

        Notification::make()
            ->title($users->count().' kişiye gönderildi')
            ->body($withoutDevice->isEmpty()
                ? 'Telefonlarına bir dakika içinde ulaşır.'
                : 'Telefonu kayıtlı olmayanlar yalnız paneldeki zilde görecek: '.$withoutDevice->implode(', ').'.')
            ->success()
            ->send();
    }
}
