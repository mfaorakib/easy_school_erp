<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * "These students of your class have become critical" — sent to a class teacher by
 * `students:risk-scan` (Academic > At-risk students). One notification per teacher per scan,
 * naming every student who newly crossed into critical, so a first scan of a big school is
 * one message and not a flood.
 */
class StudentAtRisk extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{id:int,name:string,flags:list<string>}>  $students  who became critical, with the flag labels
     */
    public function __construct(private readonly array $students) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        $names = collect($this->students)->take(3)->map(fn ($s) => $s['name'].' ('.implode(', ', $s['flags']).')')->implode('; ');
        $more = count($this->students) - 3;

        return [
            'icon' => 'fa-solid fa-triangle-exclamation',
            'title' => __('p10.notif_title', ['count' => count($this->students)]),
            'body' => $names.($more > 0 ? ' '.__('p10.notif_more', ['count' => $more]) : ''),
            'url' => route('academic.risk.index', ['severity' => 'critical']),
            'students' => collect($this->students)->pluck('id')->all(),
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
            ->options(['TTL' => 3600]);
    }
}
