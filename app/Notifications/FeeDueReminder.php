<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * "Your child owes BDT X" — sent to a student's own login and their
 * guardian's. Raised by `fees:remind-due` (see SendFeeDueReminders and
 * FeeReminderService), not by any user action, so it is queued like every
 * other notification here.
 *
 * Carries the total that is due (or about to be) for one student rather than
 * one reminder per unpaid fee: a guardian wants "what do I owe", not five
 * separate pings. It says so plainly when something is already overdue.
 */
class FeeDueReminder extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $studentName  the student the due belongs to — a guardian
     *                               may have several children, so the reminder
     *                               has to say which one it is about.
     * @param  bool  $overdue  at least one of the counted fees is past its due date
     */
    public function __construct(
        private readonly string $studentName,
        private readonly float $due,
        private readonly int $feeCount,
        private readonly bool $overdue = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        $params = [
            'student' => $this->studentName,
            'amount' => number_format($this->due, 0),
            'count' => $this->feeCount,
        ];

        return [
            'icon' => 'fa-solid fa-triangle-exclamation',
            'title' => $this->overdue ? __('fr.notif_overdue_title') : __('ui.notif_fee_due'),
            'body' => $this->overdue ? __('fr.notif_overdue_body', $params) : __('ui.notif_fee_due_body', $params),
            'url' => route('portal.dashboard'),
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

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->line($data['body'])
            ->action(__('ui.notif_fee_due'), route('portal.dashboard'));
    }
}
