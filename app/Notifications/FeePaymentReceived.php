<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Fees\Models\FeePayment;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Sent to Admin/Accountant users when a fee payment is collected (manual or
 * online gateway). Queued — this fires inside FeeService::collect()'s DB
 * transaction, and the WebPush channel makes a real HTTP call per recipient;
 * running that synchronously would hold the fee_assignments/fee_payments
 * row locks open for as long as the push provider takes to respond.
 */
class FeePaymentReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly FeePayment $payment) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        $student = optional(optional($this->payment->assignment)->student);

        return [
            'icon'  => 'fa-solid fa-sack-dollar',
            'title' => __('ui.notif_fee_payment'),
            'body'  => number_format((float) $this->payment->amount, 0).' — '.($student->full_name ?? '—'),
            'url'   => $student->id ? route('academic.students.show', $student->id) : route('fees.collect.index'),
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
            ->options(['TTL' => 300]);
    }
}
