<?php

namespace App\Filament\Resources\SentNotifications\Pages;

use App\Filament\Resources\SentNotifications\SentNotificationResource;
use App\Filament\Resources\Users\Actions\SendMessageAction;
use Filament\Resources\Pages\ListRecords;

class ListSentNotifications extends ListRecords
{
    protected static string $resource = SentNotificationResource::class;

    public function getSubheading(): ?string
    {
        return 'Kişi başına bir satır. "Telefon": bildirimin kişinin cihazlarına ulaşıp ulaşmadığı. '
            .'"Zilde": paneldeki zil listesinde okunup okunmadığı.';
    }

    protected function getHeaderActions(): array
    {
        return [
            SendMessageAction::header(),
        ];
    }
}
