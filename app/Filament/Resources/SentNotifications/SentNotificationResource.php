<?php

namespace App\Filament\Resources\SentNotifications;

use App\Filament\Resources\SentNotifications\Pages\ListSentNotifications;
use App\Models\SentNotification;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Gönderilen Bildirimler: kime ne gitti, telefonuna ulaştı mı, paneldeki zilde okudu mu.
 *
 * Kişi başına bir satır. Yalnız süper yönetici görür; kayıt eklenmez ve düzenlenmez.
 */
class SentNotificationResource extends Resource
{
    protected static ?string $model = SentNotification::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Ayarlar';

    protected static ?string $navigationLabel = 'Gönderilen Bildirimler';

    protected static ?string $modelLabel = 'Bildirim';

    protected static ?string $pluralModelLabel = 'Gönderilen Bildirimler';

    protected static ?string $slug = 'gonderilen-bildirimler';

    protected static ?int $navigationSort = 80;

    public static function canViewAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return static::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['notifiable', 'delivery']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Tarih')->sortable()
                    ->formatStateUsing(fn ($state) => $state->timezone('Europe/Istanbul')->format('d.m.Y H:i'))
                    ->description(fn (SentNotification $r) => $r->created_at->locale('tr')->diffForHumans()),
                TextColumn::make('type')->label('Tür')->badge()
                    ->formatStateUsing(fn (SentNotification $r) => $r->type_label)
                    ->color(fn (SentNotification $r) => SentNotification::TYPE_COLORS[$r->type] ?? 'gray'),
                TextColumn::make('data.title')->label('Bildirim')->weight('semibold')
                    ->description(fn (SentNotification $r) => str($r->data['body'] ?? '')->limit(90))
                    ->wrap(),
                TextColumn::make('notifiable.name')->label('Kime')->placeholder('silinmiş kullanıcı'),
                TextColumn::make('phone')->label('Telefon')->badge()
                    ->getStateUsing(fn (SentNotification $r) => $r->delivery?->label ?? 'Sırada')
                    ->color(fn (SentNotification $r) => $r->delivery?->color ?? 'gray')
                    ->tooltip(fn (SentNotification $r) => $r->delivery === null
                        ? 'Kuyruk işçisi henüz göndermedi. Bir dakikadan uzun sürüyorsa Sistem Komutları\'nda kuyruğu kontrol edin.'
                        : ($r->delivery->devices === 0 ? 'Kişi hiçbir cihazda bildirimi açmamış; yalnız paneldeki zilde görür.' : null)),
                TextColumn::make('read_at')->label('Zilde')->badge()
                    ->getStateUsing(fn (SentNotification $r) => $r->read_at ? 'Okundu' : 'Okunmadı')
                    ->color(fn (SentNotification $r) => $r->read_at ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tür')->options(SentNotification::TYPES),
                SelectFilter::make('notifiable_id')->label('Kime')
                    ->options(fn () => User::query()->ordered()->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q
                        ->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $id))),
                TernaryFilter::make('read_at')->label('Zilde okundu')->nullable(),
            ])
            ->recordActions([
                Action::make('open')->label('Aç')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (SentNotification $r) => $r->target_url)
                    ->visible(fn (SentNotification $r) => filled($r->target_url)),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('created_at', 'desc')
            ->poll('30s');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSentNotifications::route('/'),
        ];
    }
}
