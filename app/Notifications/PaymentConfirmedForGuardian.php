<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Fees\Models\FeePayment;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Sent to a student's own login and their guardian's login when a fee
 * payment is recorded for that student. Queued for the same reason as
 * FeePaymentReceived — see that class's docblock.
 */
class PaymentConfirmedForGuardian extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly FeePayment $payment) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'icon'  => 'fa-solid fa-circle-check',
            'title' => __('ui.notif_payment_confirmed'),
            'body'  => __('ui.notif_payment_confirmed_body', [
                'amount' => number_format((float) $this->payment->amount + (float) $this->payment->fine, 0),
                'receipt' => $this->payment->receipt_no,
            ]),
            'url' => route('portal.payments.receipt', $this->payment),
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
