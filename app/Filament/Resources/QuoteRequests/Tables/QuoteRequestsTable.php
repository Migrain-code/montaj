<?php

namespace App\Filament\Resources\QuoteRequests\Tables;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class QuoteRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Kart görünümü: telefonda tablo sığmıyordu. Telefon ve tablette tek, geniş ekranda iki sütun (yan menüyle üç sütun kartları taşırıyordu).
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('name')->label('Ad Soyad')
                            ->searchable()
                            ->weight(FontWeight::Bold)
                            ->size(TextSize::Large),
                        TextColumn::make('status')->label('Durum')
                            ->formatStateUsing(fn (string $state) => QuoteRequest::STATUSES[$state] ?? $state)
                            ->badge()
                            ->color(fn (string $state) => QuoteRequest::STATUS_COLORS[$state] ?? 'gray')
                            ->grow(false),
                    ]),
                    TextColumn::make('service.title')->label('Hizmet')
                        ->icon(Heroicon::OutlinedWrenchScrewdriver)
                        ->placeholder('Hizmet seçilmedi')
                        ->weight(FontWeight::Medium),
                    TextColumn::make('location_label')->label('Konum')
                        ->getStateUsing(fn (QuoteRequest $record) => $record->location_label ?: null)
                        ->icon(Heroicon::OutlinedMapPin)
                        ->placeholder('Konum yok'),
                    TextColumn::make('phone')->label('Telefon')
                        ->icon(Heroicon::OutlinedPhone)
                        ->searchable()
                        ->copyable()
                        ->copyMessage('Kopyalandı'),
                    TextColumn::make('message')->label('Açıklama')
                        ->color('gray')
                        ->lineClamp(2)
                        ->wrap(),
                    Split::make([
                        TextColumn::make('created_at')->label('Tarih')
                            ->since()
                            ->dateTimeTooltip('d.m.Y H:i')
                            ->icon(Heroicon::OutlinedClock)
                            ->color('gray')
                            ->size(TextSize::Small)
                            ->sortable()
                            ->grow(false),
                        TextColumn::make('preferred_date')->label('Tercih edilen gün')
                            ->date('d.m.Y')
                            ->icon(Heroicon::OutlinedCalendarDays)
                            ->color('gray')
                            ->size(TextSize::Small)
                            ->sortable()
                            ->grow(false),
                        TextColumn::make('photos')->label('Foto')
                            ->getStateUsing(fn (QuoteRequest $record) => ($count = count($record->photos ?? [])) ? $count.' foto' : null)
                            ->icon(Heroicon::OutlinedPhoto)
                            ->color('info')
                            ->size(TextSize::Small),
                    ]),
                    TextColumn::make('assignee.name')->label('Montajcı')
                        ->placeholder('Montajcı atanmadı')
                        ->icon(Heroicon::OutlinedUser)
                        ->badge()
                        ->color(fn (?string $state) => $state ? 'success' : 'gray')
                        // Montajcı zaten yalnız kendi işlerini görür; kendi adını göstermeye gerek yok.
                        ->visible(fn () => ! auth()->user()?->isInstaller()),
                ])->space(2),
            ])
            ->contentGrid(['xl' => 2])
            ->modifyQueryUsing(fn ($query) => $query->with(['province', 'district']))
            ->recordUrl(fn (QuoteRequest $record) => QuoteRequestResource::getUrl('view', ['record' => $record]))
            ->filters([
                SelectFilter::make('status')->label('Durum')->options(QuoteRequest::STATUSES),
                SelectFilter::make('province_id')->label('İl')->relationship('province', 'name')->preload(),
                SelectFilter::make('service_id')->label('Hizmet')->relationship('service', 'title')->preload(),
                SelectFilter::make('assigned_to')
                    ->label('Montajcı')
                    ->options(fn () => User::query()->installers()->active()->ordered()->pluck('name', 'id'))
                    ->placeholder('Hepsi')
                    // Montajcı zaten yalnız kendi kayıtlarını görür; filtre ona gereksiz.
                    ->visible(fn () => ! auth()->user()?->isInstaller()),
                Filter::make('unassigned')
                    ->label('Atanmamış talepler')
                    ->query(fn ($query) => $query->whereNull('assigned_to'))
                    ->visible(fn () => ! auth()->user()?->isInstaller()),
            ])
            ->recordActions([
                Action::make('call')
                    ->label('Ara')
                    ->icon(Heroicon::OutlinedPhone)
                    ->url(fn (QuoteRequest $record) => 'tel:'.phone_digits($record->phone)),
                Action::make('whatsapp')
                    ->label('WhatsApp')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->url(fn (QuoteRequest $record) => 'https://wa.me/'.ltrim(phone_digits($record->phone), '+'))
                    ->openUrlInNewTab(),
                Action::make('status')
                    ->label('Durum')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->visible(fn (QuoteRequest $record) => auth()->user()?->can('update', $record) ?? false)
                    ->schema([
                        ToggleButtons::make('status')
                            ->hiddenLabel()
                            ->inline()
                            ->options(QuoteRequest::STATUSES)
                            ->colors(QuoteRequest::STATUS_COLORS)
                            ->required(),
                    ])
                    ->fillForm(fn (QuoteRequest $record) => ['status' => $record->status])
                    ->modalHeading(fn (QuoteRequest $record) => $record->name.' · durum')
                    ->modalSubmitActionLabel('Kaydet')
                    ->modalWidth(Width::Small)
                    ->action(function (QuoteRequest $record, array $data) {
                        $record->update(['status' => $data['status']]);

                        Notification::make()->title('Durum: '.$record->status_label)->success()->send();
                    }),
                Action::make('assign')
                    ->label(fn (QuoteRequest $record) => $record->assigned_to ? 'Değiştir' : 'Ata')
                    ->tooltip(fn (QuoteRequest $record) => $record->assigned_to ? 'Montajcıyı değiştir' : 'Montajcıya ata')
                    ->icon('heroicon-o-user-plus')
                    ->color(fn (QuoteRequest $record) => $record->assigned_to ? 'gray' : 'primary')
                    // Yalnız süper yönetici ve müşteri temsilcisi atar.
                    ->visible(fn (QuoteRequest $record) => auth()->user()?->can('assign', $record) ?? false)
                    ->schema([
                        Select::make('assigned_to')
                            ->label('Montajcı')
                            ->options(fn () => User::query()->installers()->active()->ordered()
                                ->get()
                                ->mapWithKeys(fn (User $u) => [
                                    $u->id => $u->name.' — '.$u->assignedQuotes()
                                        ->whereNotIn('status', [QuoteRequest::STATUS_COMPLETED, QuoteRequest::STATUS_CANCELLED])
                                        ->count().' açık iş',
                                ]))
                            ->required()
                            ->native(false)
                            ->helperText('Yanındaki sayı, o montajcının bitmemiş iş sayısıdır.'),
                        Textarea::make('assignment_note')
                            ->label('Montajcıya not')
                            ->rows(3)
                            ->placeholder('Adres tarifi, kat/asansör durumu, özel talepler...'),
                    ])
                    ->modalHeading('Talebi montajcıya ata')
                    ->modalSubmitActionLabel('Ata')
                    ->fillForm(fn (QuoteRequest $record) => [
                        'assigned_to' => $record->assigned_to,
                        'assignment_note' => $record->assignment_note,
                    ])
                    ->action(function (QuoteRequest $record, array $data) {
                        $installer = User::findOrFail($data['assigned_to']);
                        $record->assignTo($installer, auth()->user(), $data['assignment_note'] ?? null);

                        Notification::make()
                            ->title('Talep atandı')
                            ->body($record->name.' → '.$installer->name)
                            ->success()->send();
                    }),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_assign')
                        ->label('Seçilenleri montajcıya ata')
                        ->icon('heroicon-o-user-plus')
                        ->color('primary')
                        ->visible(fn () => auth()->user()?->assignsQuotes() ?? false)
                        ->schema([
                            Select::make('assigned_to')->label('Montajcı')
                                ->options(fn () => User::query()->installers()->active()->ordered()->pluck('name', 'id'))
                                ->required()->native(false),
                            Textarea::make('assignment_note')->label('Ortak not')->rows(2),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $installer = User::findOrFail($data['assigned_to']);

                            foreach ($records as $record) {
                                $record->assignTo($installer, auth()->user(), $data['assignment_note'] ?? null);
                            }

                            Notification::make()
                                ->title($records->count().' talep atandı')
                                ->body('Montajcı: '.$installer->name)
                                ->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('mark_contacted')
                        ->label('İletişime geçildi olarak işaretle')
                        ->icon('heroicon-o-check')
                        ->action(fn (Collection $records) => $records->each->update(['status' => QuoteRequest::STATUS_CONTACTED]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('60s');
    }
}
