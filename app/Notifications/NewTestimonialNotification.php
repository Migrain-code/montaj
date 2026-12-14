<?php

namespace App\Notifications;

use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Models\Testimonial;
use App\Notifications\Channels\WebPushChannel;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/** Siteden yeni müşteri yorumu geldi, onay bekliyor. Alıcılar: içeriği yöneten kullanıcılar. */
class NewTestimonialNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    public function __construct(public Testimonial $testimonial)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class, 'database'];
    }

    public function toWebPush(object $notifiable): WebPushMessage
    {
        return new WebPushMessage('Yeni müşteri yorumu', $this->summary(), $this->url(), 'testimonial-'.$this->testimonial->getKey());
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return PanelNotification::make()
            ->title('Yeni müşteri yorumu')
            ->body($this->summary())
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->iconColor('warning')
            ->actions([
                Action::make('open')->label('Yorumu incele')->button()->url($this->url())->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    /** "★★★★★ · Ayşe K. · Çorlu — onay bekliyor" */
    protected function summary(): string
    {
        $t = $this->testimonial;

        return collect([str_repeat('★', $t->rating), $t->name, $t->location])->filter()->implode(' · ').' — onay bekliyor';
    }

    protected function url(): string
    {
        return TestimonialResource::getUrl('index', ['tab' => 'pending'], panel: 'admin');
    }
}
