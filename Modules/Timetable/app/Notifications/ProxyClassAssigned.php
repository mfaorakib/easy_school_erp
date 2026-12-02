<?php

namespace Modules\Timetable\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Sent to a teacher's own user account when they are given proxy (substitute) classes.
 * One notification per teacher per save, however many periods it covers.
 *
 * It carries plain data (no models), so a queued copy needs nothing from the database, and the
 * words are chosen in the RECIPIENT's language when it is built, not the admin's who assigned it.
 */
class ProxyClassAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, array{class:string, period:string, subject:string, absent:?string}>  $items
     */
    public function __construct(
        private readonly string $date,
        private readonly array $items,
        private readonly int $staffId,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        $locale = $this->localeOf($notifiable);
        $n = count($this->items);
        $date = Carbon::parse($this->date);

        $lines = collect($this->items)->take(3)->map(function (array $i) use ($locale) {
            $line = $i['class'].' · '.$i['period'].($i['subject'] !== '' ? ' ('.$i['subject'].')' : '');

            return $i['absent'] ? $line.' — '.__('p6.notif_for_teacher', ['name' => $i['absent']], $locale) : $line;
        })->implode('; ');

        if ($n > 3) {
            $lines .= ' '.__('p6.notif_and_more', ['n' => $n - 3], $locale);
        }

        return [
            'icon' => 'fa-solid fa-person-chalkboard',
            'title' => $n === 1
                ? __('p6.notif_assigned_one', [], $locale)
                : __('p6.notif_assigned_many', ['n' => $n], $locale),
            'body' => $date->format('d M Y').': '.$lines,
            'url' => route('timetable.proxy.index', ['from' => $this->date, 'to' => $this->date, 'substitute_id' => $this->staffId]),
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

    private function localeOf(object $notifiable): string
    {
        $locale = $notifiable->locale ?? null;

        return is_string($locale) && array_key_exists($locale, config('locales.available', [])) ? $locale : app()->getLocale();
    }
}
