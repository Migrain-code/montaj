<?php

namespace App\Filament\Resources\Testimonials\Pages;

use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Models\Testimonial;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageTestimonials extends ManageRecords
{
    protected static string $resource = TestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Elle yorum ekle'),
        ];
    }

    public function getTabs(): array
    {
        $pending = Testimonial::query()->pending()->count();

        return [
            'all' => Tab::make('Tümü'),
            'pending' => Tab::make('Onay bekleyen')
                ->badge($pending ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->pending()),
            'published' => Tab::make('Yayında')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', true)),
        ];
    }

    /** Bekleyen yorum varsa sayfa doğrudan onları gösterir. */
    public function getDefaultActiveTab(): string|int|null
    {
        return Testimonial::query()->pending()->exists() ? 'pending' : 'all';
    }
}
