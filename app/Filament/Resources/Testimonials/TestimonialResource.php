<?php

namespace App\Filament\Resources\Testimonials;

use App\Filament\Resources\Testimonials\Pages\ManageTestimonials;
use App\Models\Testimonial;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class TestimonialResource extends Resource
{
    protected static ?string $model = Testimonial::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'İçerik';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Müşteri Yorumu';

    protected static ?string $pluralModelLabel = 'Müşteri Yorumları';

    protected static ?string $recordTitleAttribute = 'name';

    /** Menüde onay bekleyen yorum sayısı. */
    public static function getNavigationBadge(): ?string
    {
        $count = Testimonial::query()->pending()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Onay bekleyen yorum';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('name')->label('Müşteri adı')->required()->maxLength(100)->helperText('Örn: Ayşe K.'),
                TextInput::make('location')->label('İlçe / şehir')->maxLength(100)->helperText('Örn: Çorlu'),
                Select::make('service_id')->label('Hizmet (isteğe bağlı)')->relationship('service', 'title')->preload()->searchable(),
                Select::make('rating')->label('Yıldız')->options([5 => '5', 4 => '4', 3 => '3', 2 => '2', 1 => '1'])->default(5)->required(),
                Textarea::make('comment')->label('Yorum')->required()->rows(4)->maxLength(1000)->columnSpanFull()
                    ->helperText('Yalnızca gerçek müşteri yorumları ekleyin.'),
                TextEntry::make('site_info')->label('Siteden gelen yorum')
                    ->state(fn (?Testimonial $record) => 'Gönderilme: '.$record?->created_at?->format('d.m.Y H:i')
                        .' · İletişim (yayınlanmaz): '.($record?->contact ?: 'bırakılmadı'))
                    ->visible(fn (?Testimonial $record) => $record?->source === Testimonial::SOURCE_SITE)
                    ->columnSpanFull(),
                Toggle::make('is_active')->label('Yayında')->default(true)
                    ->helperText('Siteden gelen yorum, bu açılınca yayınlanır.'),
                TextInput::make('sort_order')->label('Sıra')->numeric()->default(0),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Müşteri')->searchable()->weight('semibold'),
                TextColumn::make('location')->label('Bölge')->placeholder('-'),
                TextColumn::make('rating')->label('Puan')->formatStateUsing(fn (int $state) => str_repeat('★', $state).str_repeat('☆', 5 - $state))->color('warning'),
                TextColumn::make('comment')->label('Yorum')->limit(70)->wrap(),
                TextColumn::make('service.title')->label('Hizmet')->placeholder('-')->toggleable(),
                TextColumn::make('source')->label('Kaynak')->badge()
                    ->formatStateUsing(fn (string $state) => $state === Testimonial::SOURCE_SITE ? 'Siteden' : 'Elle')
                    ->color(fn (string $state) => $state === Testimonial::SOURCE_SITE ? 'info' : 'gray'),
                TextColumn::make('contact')->label('İletişim')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Tarih')->date('d.m.Y')->sortable()->toggleable(),
                ToggleColumn::make('is_active')->label('Yayında')
                    ->afterStateUpdated(function (Testimonial $record, bool $state) {
                        if ($state && $record->approved_at === null) {
                            $record->forceFill(['approved_at' => now()])->save();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('approve')->label('Onayla')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (Testimonial $record) => $record->isPending() && auth()->user()?->can('update', $record))
                    ->action(fn (Testimonial $record) => $record->approve())
                    ->successNotificationTitle('Yorum yayınlandı'),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')->label('Seçilenleri onayla')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                        ->visible(fn () => auth()->user()?->can('update', Testimonial::class))
                        ->action(fn (Collection $records) => $records->each->approve())
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->reorderable('sort_order')
            ->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTestimonials::route('/'),
        ];
    }
}
