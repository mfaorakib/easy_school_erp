<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A message a person at the school sent through "Send message".
 *
 * The words are already final (placeholders were filled per recipient before this is built), so this
 * only carries them: into the bell every user has, and onto the phone as a push if that device opted in.
 * Free to send, unlike SMS - and, like every push, it only reaches people who have a login and turned
 * notifications on; the Send message screen says how many that is before anything is sent.
 */
class SchoolMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $title,
        private readonly string $body,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'icon' => 'fa-solid fa-bullhorn',
            'title' => $this->title,
            'body' => $this->body,
            // Where this person lands: their own portal, or the staff area.
            'url' => url($notifiable->homePath()),
        ];
    }

    public function toWebPush(object $notifiable, $notification): WebPushMessage
    {
        $data = $this->toArray($notifiable);

        return (new WebPushMessage)
            ->title($data['title'])
            ->icon('/icons/icon-192.png')
            ->body($data['body'])
            ->data(['url' => $data['url']])
            // A school notice is still worth reading a day later; a minute-old fee reminder is not.
            ->options(['TTL' => 86400]);
    }
}
